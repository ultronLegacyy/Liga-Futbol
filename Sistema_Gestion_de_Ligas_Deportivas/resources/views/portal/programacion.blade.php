@extends('layouts.portal')

@section('title', 'Programación de partidos')

@section('descripcion', 'Programación semanal de partidos de la Liga Municipal de Fútbol: fecha, hora, cancha y equipos.')

@section('estilos')
    .periodo { margin: 0; font-size: 1.0625rem; font-weight: 600; color: var(--blanco) !important; }
    .resumen { margin: .25rem 0 1.25rem; }
    .semanas { margin-top: 1.25rem; }

    .dia { margin: 0 0 1.5rem; }
    .dia h2 { color: var(--texto); }
    .dia h2 time { display: inline-block; padding-bottom: .375rem; border-bottom: 4px solid var(--acento); }

    .partidos {
        display: grid;
        gap: 1rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .partido { overflow-wrap: anywhere; }
    .partido p { margin: 0; }

    .cara {
        display: grid;
        grid-template-columns: 3.75rem minmax(0, 1fr) 3.75rem;
        align-items: center;
        gap: .5rem;
        padding: 1.125rem 1rem;
        background: var(--suave);
        text-align: center;
    }

    .escudo {
        display: grid;
        place-items: center;
        width: 3.5rem;
        height: 3.5rem;
        margin: 0 auto;
        border-radius: 50%;
        color: #fff;
        font-family: var(--display);
        font-weight: 800;
        font-size: 1.125rem;
    }

    .hora { font-family: var(--display); font-weight: 800; font-size: 2rem; line-height: 1; }
    .hora .sin-hora { display: block; font-family: system-ui, sans-serif; font-style: normal; font-size: .9375rem; font-weight: 700; }

    .estado {
        display: inline-block;
        margin-top: .375rem;
        padding: .25rem .625rem;
        border-radius: .5rem;
        font-family: system-ui, sans-serif;
        font-style: normal;
        font-size: .75rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
        line-height: 1.2;
        vertical-align: middle;
        background: #fff1d6;
        color: #7a4300;
    }

    .estado-cancelado, .estado-suspendido { background: #fde4e2; color: #a3140b; }
    .estado-finalizado { background: var(--texto); color: #fff; }
    .estado-en-juego { background: var(--lima); color: var(--tinta); }

    .cuerpo { padding: 1rem 1.125rem 1.125rem; }
    .antes { display: block; margin-bottom: .375rem; color: var(--texto-secundario); font-size: .9375rem; }
    .partido .equipos { margin: 0 0 .75rem; font-size: 1.125rem; font-weight: 800; line-height: 1.3; }
    .partido .vs { color: var(--texto-secundario); font-weight: 500; }

    .partido dl { display: grid; grid-template-columns: auto 1fr; gap: .25rem .875rem; margin: 0; font-size: .9375rem; }
    .partido dt { color: var(--texto-secundario); }
    .partido dd { margin: 0; }

    @media (min-width: 40rem) {
        .partidos { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (min-width: 64rem) {
        .partidos { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
@endsection

@section('cinta')
    {{-- Cinta animada con los partidos de la semana (decorativa: el detalle accesible está en las tarjetas) --}}
    @php
        $cinta = $dias->flatten(1)->take(12);
    @endphp
    @if ($cinta->isNotEmpty())
        <div class="cinta" aria-hidden="true">
            <ul>
                {{-- Una sola copia: la cinta ya no se anima en bucle --}}
                @foreach ($cinta as $partido)
                    <li><small>{{ $partido->hora_partido ? substr($partido->hora_partido, 0, 5) : 'Por confirmar' }}</small>{{ $partido->local?->nombre ?? 'Por definir' }} vs. {{ $partido->visitante?->nombre ?? 'Por definir' }}</li>
                @endforeach
            </ul>
        </div>
    @endif
@endsection

@section('hero-tarjetas')
    {{-- Tarjetas de cristal del prototipo, con datos reales de la semana --}}
    @php
        $partidosSemana = $dias->flatten(1);
        $enJuego = $partidosSemana->firstWhere('estado', 'en juego');
        $proximo = $partidosSemana->first(fn ($p) => ! in_array($p->estado, ['finalizado', 'cancelado', 'en juego'], true));
    @endphp
    @if ($enJuego)
        <div class="vidrio vidrio-1">
            <span class="punto" aria-hidden="true"></span>
            <p><b>En juego</b><span>{{ $enJuego->local?->nombre }} vs. {{ $enJuego->visitante?->nombre }}</span></p>
        </div>
    @endif
    @if ($proximo)
        <div class="vidrio {{ $enJuego ? 'vidrio-2' : 'vidrio-1' }}">
            <span class="icono" aria-hidden="true">{{ $proximo->hora_partido ? substr($proximo->hora_partido, 0, 2) : '—' }}</span>
            <p><b>Próximo: {{ \Illuminate\Support\Carbon::parse($proximo->fecha_partido)->locale('es')->translatedFormat('D') }} {{ $proximo->hora_partido ? substr($proximo->hora_partido, 0, 5) : '' }}</b><span>{{ $proximo->cancha?->nombre ?? 'Cancha por confirmar' }}</span></p>
        </div>
    @endif
@endsection

@section('hero-cifras')
    @php
        $partidosSemana = $dias->flatten(1);
    @endphp
    <dl class="cifras">
        <div><dd>{{ $partidosSemana->count() }}</dd><dt>Partidos</dt></div>
        <div><dd>{{ $dias->count() }}</dd><dt>Días de juego</dt></div>
        <div><dd>{{ $partidosSemana->pluck('cancha_id')->filter()->unique()->count() }}</dd><dt>Canchas</dt></div>
        <div><dd>{{ $partidosSemana->pluck('jornada.grupo.categoria_id')->filter()->unique()->count() }}</dd><dt>Categorías</dt></div>
    </dl>
@endsection

@section('hero')
    <p class="etiqueta-hero"><span class="punto" aria-hidden="true"></span>Programación oficial</p>
    <h1 class="display">Programación de partidos</h1>
    <span class="linea" aria-hidden="true"></span>
    <p class="periodo">
        Semana del {{ $lunes->locale('es')->translatedFormat('j \d\e F') }} al {{ $domingo->locale('es')->translatedFormat('j \d\e F \d\e Y') }}
    </p>
    {{-- Bloque @php (no en línea): Blade empata un @php( en línea con el siguiente @endphp --}}
    @php
        $totalPartidos = $dias->sum(fn ($partidos) => $partidos->count());
    @endphp
    <p class="resumen">{{ $totalPartidos === 1 ? '1 partido publicado' : $totalPartidos.' partidos publicados' }} · fecha, hora, cancha y equipos.</p>

    <nav aria-label="Cambiar de semana">
        <ul class="chips semanas">
            <li><a href="{{ route('portal.programacion', ['semana' => $lunes->subWeek()->toDateString()]) }}"><span class="flecha flecha-atras" aria-hidden="true">←</span> Semana anterior</a></li>
            @unless ($esSemanaActual)
                <li><a href="{{ route('portal.programacion') }}">Semana actual</a></li>
            @endunless
            <li><a href="{{ route('portal.programacion', ['semana' => $lunes->addWeek()->toDateString()]) }}">Semana siguiente <span class="flecha" aria-hidden="true">→</span></a></li>
        </ul>
    </nav>
@endsection

@section('content')
    @php
        $fecha = static fn ($dia, string $formato): string => \Illuminate\Support\Str::ucfirst($dia->locale('es')->translatedFormat($formato));
        $etiquetas = [
            'en juego' => 'En juego',
            'finalizado' => 'Finalizado',
            'suspendido' => 'Suspendido',
            'cancelado' => 'Cancelado',
            'reprogramado' => 'Reprogramado',
        ];
        // Escudo genérico: iniciales del equipo y un color estable calculado de su nombre (sin imágenes externas)
        $escudo = static function (?string $nombre): array {
            $palabras = preg_split('/\s+/u', trim((string) $nombre), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
            $iniciales = mb_strtoupper(mb_substr($palabras[0], 0, 1).(isset($palabras[1]) ? mb_substr($palabras[1], 0, 1) : mb_substr($palabras[0], 1, 1)));

            return [$iniciales, crc32((string) $nombre) % 360];
        };
    @endphp

    {{-- Respuesta 52 del PO: una jornada que vuelve a revisión no desaparece sin avisar --}}
    @if ($jornadasEnActualizacion->isNotEmpty())
        <div class="aviso" role="status">
            <p>Se está actualizando la programación de:</p>
            <ul>
                @foreach ($jornadasEnActualizacion as $jornada)
                    <li>Jornada {{ $jornada->numero_jornada }}@if ($jornada->grupo?->categoria) de {{ $jornada->grupo->categoria->nombre }} ({{ $jornada->grupo->categoria->rama }})@endif @if ($jornada->grupo?->nombre) · {{ $jornada->grupo->nombre }}@endif</li>
                @endforeach
            </ul>
            <p>Sus partidos se mostrarán aquí cuando se publique de nuevo.</p>
        </div>
    @endif

    {{-- Respuesta 53 del PO: en la semana original se avisa a dónde se movió cada partido reprogramado --}}
    @if ($reprogramadosFuera->isNotEmpty())
        <div class="aviso" role="status">
            <p>Partidos de esta semana que se reprogramaron:</p>
            <ul>
                @foreach ($reprogramadosFuera as $movido)
                    @php($nuevaFecha = \Carbon\CarbonImmutable::parse($movido->fecha_partido))
                    <li>
                        {{ $movido->local?->nombre ?? 'Por definir' }} vs. {{ $movido->visitante?->nombre ?? 'Por definir' }}:
                        reprogramado al
                        <a href="{{ route('portal.programacion', ['semana' => $nuevaFecha->toDateString()]) }}">{{ $nuevaFecha->format('d/m/Y') }}@if ($movido->hora_partido), {{ substr($movido->hora_partido, 0, 5) }} h @endif</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @forelse ($dias as $dia => $partidos)
        @php($diaFecha = \Carbon\CarbonImmutable::parse($dia))
        <section class="dia" aria-labelledby="dia-{{ $dia }}">
            <h2 class="display seccion-titulo" id="dia-{{ $dia }}"><time datetime="{{ $dia }}">{{ $fecha($diaFecha, 'l j \d\e F') }}</time></h2>
            <ol class="partidos">
                @foreach ($partidos as $partido)
                    @php($categoria = $partido->jornada?->grupo?->categoria)
                    <li class="partido tarjeta">
                        <article aria-label="{{ $partido->local?->nombre }} contra {{ $partido->visitante?->nombre }}">
                            @php([$inicialesLocal, $tonoLocal] = $escudo($partido->local?->nombre))
                            @php([$inicialesVisitante, $tonoVisitante] = $escudo($partido->visitante?->nombre))
                            <div class="cara">
                                <span class="escudo" style="background: hsl({{ $tonoLocal }} 62% 30%)" aria-hidden="true">{{ $inicialesLocal }}</span>
                                <p class="hora">
                                    @if ($partido->hora_partido)
                                        <time datetime="{{ $dia }}T{{ substr($partido->hora_partido, 0, 5) }}">{{ substr($partido->hora_partido, 0, 5) }} h</time>
                                    @else
                                        <span class="sin-hora">Hora por confirmar</span>
                                    @endif
                                    @isset($etiquetas[$partido->estado])
                                        <br><span class="estado estado-{{ str_replace(' ', '-', $partido->estado) }}">{{ $etiquetas[$partido->estado] }}</span>
                                    @endisset
                                </p>
                                <span class="escudo" style="background: hsl({{ $tonoVisitante }} 62% 30%)" aria-hidden="true">{{ $inicialesVisitante }}</span>
                            </div>
                            <div class="cuerpo">
                                {{-- Respuesta 53 del PO: la fecha anterior del partido reprogramado --}}
                                @php($anterior = $partido->reprogramaciones->first())
                                @if ($anterior?->fecha_anterior)
                                    <span class="antes">Antes: {{ $anterior->fecha_anterior->format('d/m/Y') }}@if ($anterior->hora_anterior), {{ substr((string) $anterior->hora_anterior, 0, 5) }} h @endif</span>
                                @endif
                                <p class="equipos">
                                    {{ $partido->local?->nombre ?? 'Por definir' }}
                                    <span class="vs">vs.</span>
                                    {{ $partido->visitante?->nombre ?? 'Por definir' }}
                                </p>
                                <dl>
                                    <dt>Cancha</dt>
                                    <dd>{{ $partido->cancha?->nombre ?? 'Por confirmar' }}@if ($partido->cancha?->direccion_ubicacion) · {{ $partido->cancha->direccion_ubicacion }}@endif</dd>
                                    @if ($categoria)
                                        <dt>Categoría</dt>
                                        <dd>{{ $categoria->nombre }} ({{ $categoria->rama }})@if ($partido->jornada?->grupo?->nombre) · {{ $partido->jornada->grupo->nombre }}@endif</dd>
                                    @endif
                                    @if ($partido->jornada?->grupo?->temporada?->esEspecial())
                                        <dt>Torneo</dt>
                                        <dd>{{ $partido->jornada->grupo->temporada->etiquetaTipo() }} · {{ $partido->jornada->grupo->temporada->nombre }}</dd>
                                    @endif
                                    <dt>Jornada</dt>
                                    <dd>{{ $partido->jornada?->numero_jornada }}</dd>
                                </dl>
                            </div>
                        </article>
                    </li>
                @endforeach
            </ol>
        </section>
    @empty
        <div class="vacio" role="status">
            <p>No hay partidos publicados para esta semana.</p>
            @if ($siguienteConPartidos)
                <p><a href="{{ route('portal.programacion', ['semana' => $siguienteConPartidos->toDateString()]) }}">Ver la semana del {{ $siguienteConPartidos->locale('es')->translatedFormat('j \d\e F') }}, que ya tiene partidos</a></p>
            @endif
        </div>
    @endforelse
@endsection
