@extends('layouts.admin')

@section('title', 'Captura de la cédula - SGLD')
@section('header', 'Cédula arbitral')

@section('content')
@php
    $nombre = fn ($jugador) => $jugador?->persona ? $jugador->persona->apellidos.', '.$jugador->persona->nombre : 'Sin jugador';
    $equipos = [$partido->equipo_local_id => $partido->local?->nombre, $partido->equipo_visitante_id => $partido->visitante?->nombre];
    $jugadores = $cedula->alineaciones->whereNotNull('jugador_id')->mapWithKeys(fn ($fila) => [
        $fila->jugador_id => ['nombre' => $nombre($fila->jugador), 'equipo_id' => $fila->equipo_id],
    ]);
    $boton = 'min-h-12 px-4 py-3 text-base font-semibold rounded-lg focus:outline-none focus:ring-2 focus:ring-green-400';
    $campo = 'min-h-12 px-3 py-2 text-base text-white bg-gray-900 border border-gray-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-400';
    // Captura rápida (rediseño): los jugadores y los eventos para la cancha que se toca con un dedo
    $plantel = $cedula->alineaciones->whereNotNull('jugador_id')->map(fn ($fila) => [
        'id' => $fila->jugador_id, 'equipo' => $fila->equipo_id, 'nombre' => $fila->jugador?->nombreCorto() ?? 'Jugador', 'completo' => $nombre($fila->jugador),
        'numero' => $fila->numero_camiseta, 'asistio' => (bool) $fila->asistio, 'capitan' => (bool) $fila->es_capitan,
        // HU-019: el servidor rechaza alinear a quien no está habilitado; la pantalla no lo ofrece
        'habilitado' => (($elegibilidad ?? [])[$fila->jugador_id]['estado'] ?? \App\Services\ElegibilidadJugadorService::HABILITADO) === \App\Services\ElegibilidadJugadorService::HABILITADO,
    ])->values();
    $registrados = $cedula->eventos->map(fn ($evento) => ['id' => $evento->id, 'jugador' => $evento->jugador_id, 'tipo' => $evento->tipo, 'autogol' => (bool) $evento->autogol, 'minuto' => $evento->minuto])->values();
    $relojDemostracion = (bool) config('captura.reloj_demostracion');
    $inicioPartido = $partido->fecha_partido && $partido->hora_partido ? $partido->fecha_partido->format('Y-m-d').'T'.substr((string) $partido->hora_partido, 0, 5) : null;
@endphp

<div class="mx-auto max-w-6xl space-y-6" id="captura-cedula"
     data-cedula="{{ $cedula->id }}"
     data-usuario="{{ auth()->id() }}"
     data-partido="{{ $partido->id }}"
     data-url-alineacion="{{ route('cedulas.alineacion', [$partido, 0]) }}"
     data-url-marcador="{{ route('cedulas.marcador', $partido) }}"
     data-url-eventos="{{ route('cedulas.eventos', $partido) }}"
     data-url-incidencias="{{ route('cedulas.incidencias', $partido) }}"
     data-url-informe="{{ route('cedulas.informe', $partido) }}">

    <div>
        <p class="panel-eyebrow">Cédula arbitral · Partido {{ $partido->id }}</p>
        <h2 class="panel-titulo mt-1">{{ $partido->local?->nombre }} vs. {{ $partido->visitante?->nombre }}</h2>
        <div class="mt-4 flex flex-wrap gap-2">
            <span class="chip-dato"><svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor"><path d="M6 2a1 1 0 0 1 1 1v1h6V3a1 1 0 1 1 2 0v1h1a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h1V3a1 1 0 0 1 1-1Zm10 7H4v7h12V9Z"/></svg>{{ $partido->fecha_partido?->format('d/m/Y') ?? 'Sin fecha' }}</span>
            @if ($partido->hora_partido)
                <span class="chip-dato"><svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor"><path d="M10 2a8 8 0 1 1 0 16 8 8 0 0 1 0-16Zm1 4H9v5l4 2.4.9-1.6-2.9-1.7V6Z"/></svg>{{ substr((string) $partido->hora_partido, 0, 5) }}</span>
            @endif
            <span class="chip-dato"><svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor"><path d="M10 2a6 6 0 0 1 6 6c0 4.5-6 10-6 10S4 12.5 4 8a6 6 0 0 1 6-6Zm0 4a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z"/></svg>{{ $partido->cancha?->nombre ?? 'Sin cancha' }}</span>
            <span class="chip-dato"><svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor"><path d="M10 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0H3Z"/></svg>Árbitro: {{ $partido->arbitro?->persona ? $partido->arbitro->persona->nombre.' '.$partido->arbitro->persona->apellidos : 'Sin asignar' }}</span>
        </div>
    </div>

    @if (session('success'))
        <x-alert type="success" :message="session('success')" />
    @endif
    @include('cedulas._hallazgos')
    {{-- HU-037: el enlace solo aparece si el papel se puede transcribir (respuesta 51 del PO) --}}
    @can('capturarFisica', App\Models\CedulaArbitral::class)
        @inject('capturaPapel', 'App\Services\CapturaCedulaFisicaService')
        @if ($capturaPapel->motivoNoDisponible($partido, $cedula) === null)
            <p class="mb-4"><a href="{{ route('cedulas.fisica.create', $partido) }}" class="text-green-400 underline">{{ $cedula?->esDePapel() ? 'Corregir o cerrar la cédula en papel' : 'Capturar desde la cédula en papel' }}</a></p>
        @endif
    @endcan
    @if ($errors->any())
        <x-alert type="error" :message="$errors->first()" />
    @endif

    @if ($jugadoresNuevos > 0)
        <form method="POST" action="{{ route('cedulas.abrir', $partido) }}" class="bg-amber-500/10 border border-amber-500/30 rounded-xl p-4">
            @csrf
            <p class="text-amber-300 mb-3">{{ $jugadoresNuevos === 1 ? 'Hay 1 jugador nuevo' : 'Hay '.$jugadoresNuevos.' jugadores nuevos' }} en la plantilla que no están en la alineación.</p>
            <button type="submit" class="{{ $boton }} w-full sm:w-auto text-black bg-amber-400 hover:bg-amber-300">Agregarlos a la alineación</button>
        </form>
    @endif

    {{-- Estado del envío: cuántos cambios faltan y el botón para reintentar (RNF-21) --}}
    <div class="sticky top-0 z-30 bg-gray-900/95 border border-gray-700 rounded-xl p-3 flex items-center justify-between gap-3">
        <p id="estado-envio" role="status" aria-live="polite" class="text-sm text-green-400">Todo guardado</p>
        <button type="button" id="reintentar" class="{{ $boton }} text-white bg-gray-700 hover:bg-gray-600" hidden>Reintentar</button>
    </div>
    <p id="error-envio" role="alert" class="text-sm text-red-400" hidden></p>

    {{--
        Captura rápida (rediseño de la interfaz): marcador automático, minuto del reloj del partido y la cancha de cada
        equipo. Tocar a un jugador abre sus acciones; todo se guarda solo con la misma cola de envío de siempre.
    --}}
    <section id="captura-rapida" aria-label="Captura rápida" class="bg-gray-800 border border-gray-700 rounded-xl p-4 space-y-4">
        <div class="tablero-marcador">
            <p class="equipo"><x-portal.escudo :nombre="$partido->local?->nombre" :tamano="56" />{{ $partido->local?->nombre }}</p>
            <p class="cifras" aria-live="polite"><span id="rapido-goles-local">{{ $cedula->goles_local }}</span> – <span id="rapido-goles-visitante">{{ $cedula->goles_visitante }}</span></p>
            <p class="equipo"><x-portal.escudo :nombre="$partido->visitante?->nombre" :tamano="56" />{{ $partido->visitante?->nombre }}</p>
        </div>
        <p id="aviso-marcador" class="aviso-rapido error" role="status" aria-live="polite" hidden></p>
        @if ($relojDemostracion)
            {{-- Solo con captura.reloj_demostracion encendido (apagado por defecto): reloj simulado de 90' en unos 5 minutos --}}
            <div class="reloj-partido" id="reloj-partido">
                <p class="reloj-etapa">Modo demostración</p>
                <div class="reloj-cifra">
                    <span id="minuto-actual" aria-live="polite">—</span>
                    <span id="minuto-origen" class="reloj-etapa">Sin iniciar</span>
                </div>
                <div class="reloj-barra" aria-hidden="true"><span id="reloj-avance"></span><i></i></div>
                <div class="reloj-botones">
                    <button type="button" id="reloj-iniciar" class="reloj-boton principal"><span aria-hidden="true">▶</span> Iniciar partido</button>
                    <button type="button" id="reloj-pausar" class="reloj-boton" hidden><span aria-hidden="true">❚❚</span> Pausar</button>
                    <button type="button" id="reloj-finalizar" class="reloj-boton" hidden><span aria-hidden="true">■</span> Finalizar (90')</button>
                    <button type="button" id="reloj-reiniciar" class="reloj-enlace" hidden>Reiniciar reloj</button>
                </div>
            </div>
        @else
            {{-- Minuto real desde la hora programada, o a mano con − y + --}}
            <div class="reloj-partido" id="reloj-partido">
                <div class="reloj-cifra">
                    <span id="minuto-actual" aria-live="polite">—</span>
                    <span id="minuto-origen" class="reloj-etapa">reloj real</span>
                </div>
                <div class="reloj-botones">
                    <button type="button" id="minuto-menos" class="reloj-boton" aria-label="Restar un minuto">−</button>
                    <button type="button" id="minuto-mas" class="reloj-boton" aria-label="Sumar un minuto">+</button>
                    <button type="button" id="minuto-real" class="reloj-enlace" hidden>Usar el reloj real</button>
                </div>
            </div>
        @endif
        <p id="aviso-rapido" class="aviso-rapido" role="status" aria-live="polite" hidden></p>
        <p class="text-sm text-gray-400">En la cancha están los que asistieron. Toca a un jugador para registrar <strong>gol, tarjeta o autogol</strong>, o para marcar que no vino. Cada gol que registres aquí actualiza el marcador.</p>
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($equipos as $equipoId => $equipoNombre)
                <div>
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h3 class="font-semibold text-white">{{ $equipoNombre }}</h3>
                        <button type="button" class="rounded-lg px-3 py-2 text-xs font-bold text-gray-950 bg-celeste" data-titulares="{{ $equipoId }}">Marcar 11 titulares</button>
                    </div>
                    <div class="relative aspect-[3/4] max-h-[460px] overflow-hidden rounded-2xl" style="background: repeating-linear-gradient(180deg, #34a853 0 12.5%, #2e9a4b 12.5% 25%)" data-cancha-rapida="{{ $equipoId }}" data-color="{{ $loop->first ? '#c81e3a' : '#1f5eff' }}">
                        <span class="pointer-events-none absolute inset-[3%] rounded-md border-2 border-white/75"></span>
                        <span class="pointer-events-none absolute inset-x-[3%] top-1/2 border-t-2 border-white/75"></span>
                        <span class="pointer-events-none absolute left-1/2 top-1/2 aspect-square w-[22%] -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white/75"></span>
                    </div>
                    <p class="mt-3 text-xs font-semibold text-gray-400">No han llegado (toca para marcar que sí vino)</p>
                    <div class="mt-1 flex flex-wrap gap-2" data-banca-rapida="{{ $equipoId }}"></div>
                    <p class="mt-3 text-xs font-semibold text-gray-400" data-fuera-titulo="{{ $equipoId }}" hidden>Expulsados</p>
                    <div class="mt-1 flex flex-wrap gap-2" data-fuera-rapida="{{ $equipoId }}"></div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Acciones del jugador tocado: botones grandes, abajo en el celular --}}
    <div id="hoja-jugador" class="fixed inset-x-0 bottom-0 z-50 hidden p-3 md:static md:p-0" role="dialog" aria-label="Acciones del jugador">
        <div class="hoja-tarjeta">
            <div class="hoja-cabeza">
                <span id="hoja-dorsal" class="hoja-dorsal" aria-hidden="true"></span>
                <div class="min-w-0 flex-1">
                    <p id="hoja-nombre" class="hoja-nombre"></p>
                    <p id="hoja-minuto" class="hoja-minuto"></p>
                </div>
                <button type="button" id="hoja-cerrar" class="hoja-cerrar" aria-label="Cerrar">✕</button>
            </div>
            <p id="hoja-nota" class="hoja-nota" hidden></p>
            <div class="hoja-acciones">
                <button type="button" data-accion="gol" class="accion-tile tono-gol"><span class="accion-icono">⚽</span><span>Gol</span></button>
                <button type="button" data-accion="amarilla" class="accion-tile tono-amarilla"><span class="accion-icono"><i class="tarjeta-mini amarilla"></i></span><span>Amarilla</span></button>
                <button type="button" data-accion="roja" class="accion-tile tono-roja"><span class="accion-icono"><i class="tarjeta-mini roja"></i></span><span>Roja</span></button>
                <button type="button" data-accion="autogol" class="accion-tile tono-autogol"><span class="accion-icono">↺</span><span>Autogol</span></button>
                <button type="button" data-accion="capitan" class="accion-tile tono-capitan"><span class="accion-icono">C</span><span>Hacer capitán</span></button>
                <button type="button" data-accion="no-vino" class="accion-tile tono-banca"><span class="accion-icono">↓</span><span>No vino</span></button>
                <button type="button" data-accion="si-vino" class="accion-tile tono-gol"><span class="accion-icono">↑</span><span>Sí vino</span></button>
            </div>
            {{-- Anular un gol de este jugador, con el motivo (HU-075, misma ruta de siempre) --}}
            <div id="hoja-anular" class="hoja-anular" hidden>
                <p class="hoja-anular-titulo">Goles de este jugador</p>
                <ul id="hoja-goles" class="hoja-goles"></ul>
                <form id="form-anular" class="hoja-anular-form" hidden>
                    <label for="motivo-anular" class="text-sm text-gray-300">¿Por qué se anula el gol?</label>
                    <input type="text" id="motivo-anular" required minlength="5" maxlength="500" placeholder="Ej. fuera de lugar, falta previa, mano">
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="reloj-boton peligro">Anular gol</button>
                        <button type="button" id="cancelar-anular" class="reloj-enlace">Cancelar</button>
                    </div>
                    <p id="error-anular" class="text-sm text-red-400" hidden></p>
                </form>
            </div>
        </div>
    </div>

    {{-- Lo de siempre, plegado: corregir el marcador, los números o un evento con minuto a mano --}}
    <details class="bg-gray-800 border border-gray-700 rounded-xl p-4">
        <summary class="cursor-pointer font-semibold text-white">Corregir a mano: marcador, números y lista de jugadores</summary>
        <div class="mt-4 space-y-6">
    {{-- Marcador --}}
    <section aria-labelledby="titulo-marcador" class="bg-gray-800 border border-gray-700 rounded-xl p-4">
        <h3 id="titulo-marcador" class="text-lg font-semibold text-white mb-3">Marcador</h3>
        <div class="grid grid-cols-2 gap-4">
            @foreach (['local' => [$partido->local?->nombre, $cedula->goles_local], 'visitante' => [$partido->visitante?->nombre, $cedula->goles_visitante]] as $lado => [$equipoNombre, $goles])
                <div class="text-center">
                    <label for="goles-{{ $lado }}" class="block text-sm text-gray-300 mb-2">{{ $equipoNombre }}</label>
                    <div class="flex items-center justify-center gap-2">
                        <button type="button" class="{{ $boton }} w-12 text-white bg-gray-700 hover:bg-gray-600" data-goles="{{ $lado }}" data-paso="-1" aria-label="Restar un gol a {{ $equipoNombre }}">−</button>
                        <input type="number" id="goles-{{ $lado }}" class="{{ $campo }} w-16 text-center text-2xl font-bold" min="0" max="99" inputmode="numeric" value="{{ $goles }}">
                        <button type="button" class="{{ $boton }} w-12 text-white bg-gray-700 hover:bg-gray-600" data-goles="{{ $lado }}" data-paso="1" aria-label="Sumar un gol a {{ $equipoNombre }}">+</button>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Alineación precargada: el árbitro marca asistencia, número y capitán, sin escribir nombres --}}
    <section aria-labelledby="titulo-alineacion" class="bg-gray-800 border border-gray-700 rounded-xl p-4">
        <h3 id="titulo-alineacion" class="text-lg font-semibold text-white mb-3">Alineación</h3>
        <div class="space-y-6">
            @foreach ($equipos as $equipoId => $equipoNombre)
                @php($filas = $cedula->alineaciones->where('equipo_id', $equipoId)->whereNotNull('jugador_id'))
                <fieldset>
                    <legend class="font-semibold text-gray-200 mb-2">{{ $equipoNombre }}</legend>
                    @if ($filas->isEmpty())
                        <p class="text-sm text-gray-400">El equipo no tiene jugadores en su plantilla.</p>
                    @else
                        <ul class="divide-y divide-gray-700">
                            @foreach ($filas as $fila)
                                <li class="py-3 flex flex-wrap items-center gap-3" data-alineacion="{{ $fila->jugador_id }}">
                                    <span class="flex-1 min-w-40 text-white">
                                        {{ $nombre($fila->jugador) }}
                                        @if ($fila->jugador && $fila->jugador->estado_elegibilidad !== 'Activo')
                                            <span class="text-xs text-amber-400">({{ $fila->jugador->estado_elegibilidad }})</span>
                                        @endif
                                        {{-- HU-019 CA3: bloqueado o no verificado, con el motivo y la regla --}}
                                        @php($estadoElegibilidad = $elegibilidad[$fila->jugador_id] ?? null)
                                        @if ($estadoElegibilidad && $estadoElegibilidad['estado'] !== \App\Services\ElegibilidadJugadorService::HABILITADO)
                                            <span class="block mt-1 text-xs {{ $estadoElegibilidad['estado'] === \App\Services\ElegibilidadJugadorService::NO_VERIFICADO ? 'text-amber-300' : 'text-red-300' }}" data-elegibilidad="{{ $estadoElegibilidad['estado'] }}">
                                                {{ $estadoElegibilidad['estado'] === \App\Services\ElegibilidadJugadorService::NO_VERIFICADO ? 'No verificado' : 'No elegible' }}:
                                                @foreach ($estadoElegibilidad['motivos'] as $motivo)
                                                    {{ $motivo['motivo'] }} <span class="text-gray-400">({{ $motivo['regla'] }})</span>
                                                @endforeach
                                            </span>
                                        @endif
                                    </span>
                                    <label class="flex items-center gap-2 text-sm text-gray-300">
                                        Núm.
                                        <input type="number" class="{{ $campo }} w-20" min="0" max="999" inputmode="numeric" data-campo="numero_camiseta" value="{{ $fila->numero_camiseta }}" aria-label="Número de camiseta de {{ $nombre($fila->jugador) }}">
                                    </label>
                                    <label class="flex items-center gap-2 min-h-12 px-3 rounded-lg bg-gray-900 text-sm text-gray-200 cursor-pointer">
                                        <input type="checkbox" class="w-6 h-6" data-campo="asistio" @checked($fila->asistio)>
                                        Asistió
                                    </label>
                                    <label class="flex items-center gap-2 min-h-12 px-3 rounded-lg bg-gray-900 text-sm text-gray-200 cursor-pointer">
                                        <input type="radio" class="w-6 h-6" name="capitan-{{ $equipoId }}" data-campo="es_capitan" @checked($fila->es_capitan)>
                                        Capitán
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </fieldset>
            @endforeach
        </div>
    </section>

    {{-- Goles y tarjetas: se elige al jugador de la alineación; la expulsión es la Roja --}}
    <section aria-labelledby="titulo-eventos" class="bg-gray-800 border border-gray-700 rounded-xl p-4">
        <h3 id="titulo-eventos" class="text-lg font-semibold text-white mb-3">Goles y tarjetas</h3>
        <form id="form-evento" class="space-y-4">
            <div>
                <label for="evento-jugador" class="block text-sm text-gray-300 mb-1">Jugador</label>
                <select id="evento-jugador" name="jugador_id" class="{{ $campo }} w-full" required>
                    <option value="">Elige al jugador</option>
                    @foreach ($equipos as $equipoId => $equipoNombre)
                        <optgroup label="{{ $equipoNombre }}">
                            @foreach ($cedula->alineaciones->where('equipo_id', $equipoId)->whereNotNull('jugador_id') as $fila)
                                <option value="{{ $fila->jugador_id }}">{{ $fila->numero_camiseta !== null ? $fila->numero_camiseta.' · ' : '' }}{{ $nombre($fila->jugador) }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <fieldset>
                <legend class="block text-sm text-gray-300 mb-1">Evento</legend>
                <div class="grid grid-cols-3 gap-2">
                    @foreach (['Gol' => 'bg-green-700', 'Amarilla' => 'bg-yellow-600', 'Roja' => 'bg-red-700'] as $tipo => $color)
                        <label class="flex items-center justify-center gap-2 min-h-12 rounded-lg {{ $color }} text-white font-semibold cursor-pointer has-[:checked]:ring-4 has-[:checked]:ring-white">
                            <input type="radio" name="tipo" value="{{ $tipo }}" class="w-5 h-5" required>
                            {{ $tipo }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="flex flex-wrap items-end gap-4">
                <div>
                    <label for="evento-minuto" class="block text-sm text-gray-300 mb-1">Minuto (opcional)</label>
                    <input type="number" id="evento-minuto" name="minuto" class="{{ $campo }} w-24" min="0" max="150" inputmode="numeric">
                </div>
                <label class="flex items-center gap-2 min-h-12 px-3 rounded-lg bg-gray-900 text-sm text-gray-200 cursor-pointer">
                    <input type="checkbox" id="evento-autogol" name="autogol" class="w-6 h-6" disabled>
                    Autogol (cuenta para el rival)
                </label>
            </div>
            <button type="submit" class="{{ $boton }} w-full text-white bg-green-600 hover:bg-green-500">Registrar evento</button>
        </form>

        <ul id="lista-eventos" class="divide-y divide-gray-700 text-sm mt-4">
            @foreach ($cedula->eventos as $evento)
                <li class="py-2 text-white">
                    <span class="inline-block w-12 text-gray-400">{{ $evento->minuto !== null ? $evento->minuto."'" : '—' }}</span>
                    {{ $evento->tipo }}{{ $evento->autogol ? ' (autogol)' : '' }} · {{ $nombre($evento->jugador) }}
                    {{-- HU-075: anular lo capturado por error, con motivo --}}
                    <details class="mt-1">
                        <summary class="inline-block py-1 text-xs text-red-300 cursor-pointer">Anular</summary>
                        <form method="POST" action="{{ route('cedulas.eventos.anular', [$partido, $evento]) }}" class="mt-2 flex flex-wrap gap-2">
                            @csrf
                            @method('DELETE')
                            <label for="motivo-evento-{{ $evento->id }}" class="sr-only">Motivo para anular el evento</label>
                            <input type="text" id="motivo-evento-{{ $evento->id }}" name="motivo" required minlength="5" maxlength="500" placeholder="Motivo de la anulación" class="{{ $campo }} flex-1 min-w-40">
                            <button type="submit" class="{{ $boton }} text-white bg-red-700 hover:bg-red-600">Anular</button>
                        </form>
                    </details>
                </li>
            @endforeach
        </ul>
    </section>

        </div>
    </details>

    <details class="bg-gray-800 border border-gray-700 rounded-xl p-4">
        <summary class="cursor-pointer font-semibold text-white">Incidencias y reporte arbitral (opcional)</summary>
        <div class="mt-4 space-y-6">
    {{-- Incidencias en texto libre --}}
    <section aria-labelledby="titulo-incidencias" class="bg-gray-800 border border-gray-700 rounded-xl p-4">
        <h3 id="titulo-incidencias" class="text-lg font-semibold text-white mb-3">Incidencias</h3>
        <form id="form-incidencia" class="space-y-4">
            <div>
                <label for="incidencia-descripcion" class="block text-sm text-gray-300 mb-1">Descripción</label>
                <textarea id="incidencia-descripcion" name="descripcion" rows="3" maxlength="1000" class="{{ $campo }} w-full" required></textarea>
            </div>
            <div class="flex flex-wrap gap-4">
                <div>
                    <label for="incidencia-minuto" class="block text-sm text-gray-300 mb-1">Minuto (opcional)</label>
                    <input type="number" id="incidencia-minuto" name="minuto" class="{{ $campo }} w-24" min="0" max="150" inputmode="numeric">
                </div>
                <div class="flex-1 min-w-40">
                    <label for="incidencia-equipo" class="block text-sm text-gray-300 mb-1">Equipo (opcional)</label>
                    <select id="incidencia-equipo" name="equipo_id" class="{{ $campo }} w-full">
                        <option value="">Ninguno</option>
                        @foreach ($equipos as $equipoId => $equipoNombre)
                            <option value="{{ $equipoId }}">{{ $equipoNombre }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="submit" class="{{ $boton }} w-full text-white bg-green-600 hover:bg-green-500">Registrar incidencia</button>
        </form>

        <ul id="lista-incidencias" class="divide-y divide-gray-700 text-sm mt-4">
            @foreach ($cedula->incidencias as $incidencia)
                <li class="py-2 text-white">
                    <span class="inline-block w-12 text-gray-400">{{ $incidencia->minuto !== null ? $incidencia->minuto."'" : '—' }}</span>
                    {{ $incidencia->descripcion }}
                    @if ($incidencia->equipo)
                        <span class="text-gray-400">· {{ $incidencia->equipo->nombre }}</span>
                    @endif
                    {{-- HU-075: anular lo capturado por error, con motivo --}}
                    <details class="mt-1">
                        <summary class="inline-block py-1 text-xs text-red-300 cursor-pointer">Anular</summary>
                        <form method="POST" action="{{ route('cedulas.incidencias.anular', [$partido, $incidencia]) }}" class="mt-2 flex flex-wrap gap-2">
                            @csrf
                            @method('DELETE')
                            <label for="motivo-incidencia-{{ $incidencia->id }}" class="sr-only">Motivo para anular la incidencia</label>
                            <input type="text" id="motivo-incidencia-{{ $incidencia->id }}" name="motivo" required minlength="5" maxlength="500" placeholder="Motivo de la anulación" class="{{ $campo }} flex-1 min-w-40">
                            <button type="submit" class="{{ $boton }} text-white bg-red-700 hover:bg-red-600">Anular</button>
                        </form>
                    </details>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- HU-075: reporte arbitral, también por la cola sin conexión --}}
    <section aria-labelledby="titulo-informe" class="bg-gray-800 border border-gray-700 rounded-xl p-4">
        <h3 id="titulo-informe" class="text-lg font-semibold text-white mb-3">Reporte arbitral</h3>
        <form id="form-informe" class="space-y-4">
            <label for="informe-arbitral" class="block text-sm text-gray-300">Lo que el árbitro reporta del partido</label>
            <textarea id="informe-arbitral" name="informe_arbitral" rows="4" maxlength="5000" class="{{ $campo }} w-full">{{ $cedula->informe_arbitral }}</textarea>
            <button type="submit" class="{{ $boton }} w-full text-white bg-green-600 hover:bg-green-500">Guardar reporte</button>
        </form>
    </section>

        </div>
    </details>

    {{-- HU-075: firmas de los capitanes y cierre, con el resumen para confirmar --}}
    @can('cerrar', [App\Models\CedulaArbitral::class, $partido])
        <a href="{{ route('cedulas.cierre', $partido) }}" class="{{ $boton }} flex items-center justify-center w-full text-black bg-amber-400 hover:bg-amber-300">
            Finalizar partido · Firmas y cierre
        </a>
    @endcan
</div>
@endsection

@push('scripts')
<script>
// Captura de la cédula sin perder datos (HU-036, RNF-21). Cada cambio lleva una clave de envío generada aquí;
// si falla la red, espera en localStorage y se reenvía en orden. El servidor ignora una clave repetida.
(function () {
    const raiz = document.getElementById('captura-cedula');
    const jugadores = @json($jugadores);
    const equipos = @json($equipos);
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const almacen = 'sgld-cedula-' + raiz.dataset.usuario + '-' + raiz.dataset.partido;
    const estado = document.getElementById('estado-envio');
    const reintentar = document.getElementById('reintentar');
    const errorEnvio = document.getElementById('error-envio');
    let enviando = false;

    // Goles y tarjetas de la cédula: los guardados más los capturados en esta pantalla
    const registrados = @json($registrados);

    // Clave UUID v4; crypto.randomUUID solo existe en HTTPS o localhost
    function nuevaClave() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        const b = window.crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 0x0f) | 0x40;
        b[8] = (b[8] & 0x3f) | 0x80;
        const h = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
        return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
    }

    function leerCola() {
        try {
            const cola = JSON.parse(localStorage.getItem(almacen) || '[]');
            return Array.isArray(cola) ? cola : [];
        } catch (e) {
            return [];
        }
    }

    function guardarCola(cola) {
        try {
            localStorage.setItem(almacen, JSON.stringify(cola));
        } catch (e) {
            mostrarError('El navegador no deja guardar los cambios pendientes: no recargues la página hasta que se envíen.');
        }
    }

    function mostrarEstado(texto, clase) {
        const pendientes = leerCola().length;
        estado.textContent = texto || (pendientes === 0 ? 'Todo guardado' : (pendientes === 1 ? '1 cambio por enviar' : pendientes + ' cambios por enviar'));
        estado.className = 'text-sm ' + (clase || (pendientes === 0 ? 'text-green-400' : 'text-amber-300'));
        reintentar.hidden = pendientes === 0;
    }

    function mostrarError(texto) {
        errorEnvio.textContent = texto;
        errorEnvio.hidden = !texto;
    }

    function textoMinuto(minuto) {
        return minuto === null || minuto === undefined || minuto === '' ? '—' : minuto + "'";
    }

    // Agrega a la lista un evento o una incidencia; los pendientes se marcan hasta que el servidor los confirma
    function agregarALista(cambio) {
        const lista = document.getElementById(cambio.tipo === 'evento' ? 'lista-eventos' : 'lista-incidencias');
        const fila = document.createElement('li');
        const minuto = document.createElement('span');
        const marca = document.createElement('span');
        const d = cambio.datos;
        let texto;

        if (cambio.tipo === 'evento') {
            const jugador = jugadores[d.jugador_id];
            texto = ' ' + d.tipo + (d.autogol ? ' (autogol)' : '') + ' · ' + (jugador ? jugador.nombre : 'Sin jugador');
        } else {
            texto = ' ' + d.descripcion + (d.equipo_id ? ' · ' + equipos[d.equipo_id] : '');
        }

        fila.className = 'py-2 text-white';
        fila.dataset.clave = d.clave_envio;
        minuto.className = 'inline-block w-12 text-gray-400';
        minuto.textContent = textoMinuto(d.minuto);
        marca.className = 'ml-2 text-xs text-amber-300';
        marca.textContent = '(por enviar)';
        fila.append(minuto, document.createTextNode(texto), marca);
        lista.append(fila);
    }

    function confirmarEnLista(clave, rechazado) {
        const marca = document.querySelector('li[data-clave="' + clave + '"] span:last-child');

        if (!marca) {
            return;
        }
        if (rechazado) {
            marca.textContent = '(no se guardó)';
            marca.className = 'ml-2 text-xs text-red-400';
        } else {
            marca.remove();
        }
    }

    function encolar(tipo, url, metodo, datos) {
        const cambio = { tipo: tipo, url: url, metodo: metodo, datos: Object.assign({ clave_envio: nuevaClave() }, datos) };
        const cola = leerCola();

        cola.push(cambio);
        guardarCola(cola);

        if (tipo === 'evento' || tipo === 'incidencia') {
            agregarALista(cambio);
        }
        // Los eventos se quedan en la cuenta de la pantalla aunque ya se hayan enviado (antes se perdían al salir de la cola)
        if (tipo === 'evento') {
            registrados.push({ id: null, clave: cambio.datos.clave_envio, jugador: datos.jugador_id, tipo: datos.tipo, autogol: !!datos.autogol, minuto: datos.minuto ?? null });
        }

        mostrarEstado();
        enviar();
    }

    // Envía los cambios en orden; se detiene en el primero que no llega y lo reintenta después
    async function enviar() {
        if (enviando) {
            return;
        }
        enviando = true;
        let aviso = '';

        try {
            while (leerCola().length > 0) {
                const cambio = leerCola()[0];
                let respuesta;

                try {
                    respuesta = await fetch(cambio.url, {
                        method: cambio.metodo,
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify(cambio.datos),
                    });
                } catch (e) {
                    aviso = ' · sin conexión';
                    return;
                }

                if (respuesta.status === 419) {
                    mostrarError('La sesión de la página expiró. Recárgala: los cambios pendientes se enviarán solos.');
                    return;
                }
                if (respuesta.status === 401) {
                    mostrarError('Tu sesión terminó. Inicia sesión otra vez y vuelve a esta cédula: los cambios pendientes se enviarán solos.');
                    return;
                }
                if (respuesta.status >= 500 || respuesta.status === 429) {
                    aviso = ' · el servidor no respondió';
                    return;
                }

                const cola = leerCola();
                cola.shift();
                guardarCola(cola);

                if (respuesta.ok) {
                    if (cambio.tipo === 'evento') {
                        try {
                            const guardado = await respuesta.json();
                            const local = registrados.find((e) => e.clave === cambio.datos.clave_envio);
                            if (local && guardado && guardado.id) local.id = guardado.id;
                        } catch (e) {
                            // Sin JSON: el evento queda sin id hasta recargar
                        }
                    }
                    confirmarEnLista(cambio.datos.clave_envio, false);
                    mostrarError('');
                } else {
                    // 422 o 403: reenviarlo no lo arregla; se descarta y se avisa
                    let mensaje = 'No se guardó un cambio.';
                    try {
                        const cuerpo = await respuesta.json();
                        const errores = cuerpo.errors ? Object.values(cuerpo.errors).flat() : [];
                        mensaje = 'No se guardó un cambio: ' + (errores[0] || cuerpo.mensaje || cuerpo.message || 'el servidor lo rechazó.');
                    } catch (e) {
                        // Respuesta sin JSON: queda el mensaje general
                    }
                    confirmarEnLista(cambio.datos.clave_envio, true);
                    if (cambio.tipo === 'evento') {
                        const i = registrados.findIndex((e) => e.clave === cambio.datos.clave_envio);
                        if (i >= 0) registrados.splice(i, 1);
                        pintarCanchas();
                        if (cambio.datos.tipo === 'Gol') actualizarMarcadorPorGoles();
                    }
                    // Una asistencia rechazada (por ejemplo, jugador suspendido) se revierte en la cancha y en la lista
                    if (cambio.tipo === 'alineacion' && 'asistio' in cambio.datos) {
                        const jugador = plantel.find((j) => j.id === parseInt(cambio.url.split('/').pop(), 10));
                        if (jugador) {
                            jugador.asistio = !cambio.datos.asistio;
                            const fila = document.querySelector('[data-alineacion="' + jugador.id + '"]');
                            if (fila) fila.querySelector('[data-campo="asistio"]').checked = jugador.asistio;
                            pintarCanchas();
                        }
                    }
                    mostrarError(mensaje + ' Recarga la página para ver lo guardado.');
                }
                mostrarEstado();
            }
        } finally {
            enviando = false;
            mostrarEstado();
            if (aviso && leerCola().length > 0) {
                estado.textContent += aviso;
            }
        }
    }

    // Marcador: cada cambio manda el marcador completo
    function enviarMarcador() {
        const local = document.getElementById('goles-local');
        const visitante = document.getElementById('goles-visitante');
        const golesLocal = Math.min(99, Math.max(0, parseInt(local.value, 10) || 0));
        const golesVisitante = Math.min(99, Math.max(0, parseInt(visitante.value, 10) || 0));

        local.value = golesLocal;
        visitante.value = golesVisitante;
        encolar('marcador', raiz.dataset.urlMarcador, 'PUT', { goles_local: golesLocal, goles_visitante: golesVisitante });
        pintarTablero();
        revisarMarcador();
    }

    document.querySelectorAll('[data-goles]').forEach((boton) => boton.addEventListener('click', () => {
        const campo = document.getElementById('goles-' + boton.dataset.goles);
        campo.value = (parseInt(campo.value, 10) || 0) + parseInt(boton.dataset.paso, 10);
        enviarMarcador();
    }));
    ['goles-local', 'goles-visitante'].forEach((id) => document.getElementById(id).addEventListener('change', enviarMarcador));

    // Alineación: asistencia, número y capitán de cada jugador
    document.querySelectorAll('[data-alineacion]').forEach((fila) => {
        const url = raiz.dataset.urlAlineacion.replace(/\/0$/, '/' + fila.dataset.alineacion);

        fila.querySelectorAll('[data-campo]').forEach((control) => control.addEventListener('change', () => {
            const datos = {};

            if (control.dataset.campo === 'numero_camiseta') {
                datos.numero_camiseta = control.value === '' ? null : parseInt(control.value, 10);
            } else if (control.dataset.campo === 'asistio') {
                datos.asistio = control.checked;
            } else if (control.checked) {
                datos.es_capitan = true;
            } else {
                return;
            }

            encolar('alineacion', url, 'PUT', datos);
        }));
    });

    // Goles y tarjetas: el autogol solo aplica a un gol
    const formEvento = document.getElementById('form-evento');
    const autogol = document.getElementById('evento-autogol');

    formEvento.querySelectorAll('input[name="tipo"]').forEach((opcion) => opcion.addEventListener('change', () => {
        autogol.disabled = opcion.value !== 'Gol';
        if (autogol.disabled) {
            autogol.checked = false;
        }
    }));

    formEvento.addEventListener('submit', (evento) => {
        evento.preventDefault();
        const datos = new FormData(formEvento);
        const minuto = datos.get('minuto');

        encolar('evento', raiz.dataset.urlEventos, 'POST', {
            jugador_id: parseInt(datos.get('jugador_id'), 10),
            tipo: datos.get('tipo'),
            minuto: minuto === '' ? null : parseInt(minuto, 10),
            autogol: autogol.checked,
        });
        formEvento.reset();
        autogol.disabled = true;
        document.getElementById('evento-jugador').focus();
    });

    // Incidencias
    const formIncidencia = document.getElementById('form-incidencia');

    formIncidencia.addEventListener('submit', (evento) => {
        evento.preventDefault();
        const datos = new FormData(formIncidencia);
        const minuto = datos.get('minuto');
        const equipo = datos.get('equipo_id');

        encolar('incidencia', raiz.dataset.urlIncidencias, 'POST', {
            descripcion: String(datos.get('descripcion')).trim(),
            minuto: minuto === '' ? null : parseInt(minuto, 10),
            equipo_id: equipo === '' ? null : parseInt(equipo, 10),
        });
        formIncidencia.reset();
        document.getElementById('incidencia-descripcion').focus();
    });

    // HU-075: reporte arbitral; manda el texto completo, como el marcador
    document.getElementById('form-informe').addEventListener('submit', (evento) => {
        evento.preventDefault();
        const texto = document.getElementById('informe-arbitral').value.trim();

        encolar('informe', raiz.dataset.urlInforme, 'PUT', { informe_arbitral: texto === '' ? null : texto });
    });

    // ===== Captura rápida (rediseño de la interfaz) =====
    // Usa las mismas rutas y la misma cola. Tocar a un jugador manda el evento o el cambio de asistencia; el marcador
    // solo se manda después de que la persona registre o anule un gol aquí (nunca al abrir la pantalla).
    const plantel = @json($plantel);
    const localId = {{ (int) $partido->equipo_local_id }};
    const visitanteId = {{ (int) $partido->equipo_visitante_id }};
    const inicioPartido = @json($inicioPartido);
    const relojDemostracion = {{ $relojDemostracion ? 'true' : 'false' }};
    let minutoManual = null;
    let elegido = null;
    let disparador = null;

    // --- Minuto ---
    // Normal: el minuto sale del reloj real desde la hora programada, o se escribe a mano con − y +.
    // Demostración (config captura.reloj_demostracion, apagada por defecto): reloj simulado de 90' en 5 minutos reales.
    const claveReloj = 'sgld-reloj-' + raiz.dataset.cedula;
    const DURACION = 5 * 60 * 1000;
    function leerReloj() {
        try { return JSON.parse(localStorage.getItem(claveReloj)) || null; } catch (e) { return null; }
    }
    function guardarReloj(r) {
        try { r ? localStorage.setItem(claveReloj, JSON.stringify(r)) : localStorage.removeItem(claveReloj); } catch (e) { /* sin almacenamiento */ }
    }
    let reloj = relojDemostracion ? leerReloj() : null;

    function minutoDelRelojReal() {
        if (!inicioPartido) return null;
        const inicio = new Date(inicioPartido).getTime();
        if (Number.isNaN(inicio)) return null;
        const transcurrido = Math.floor((Date.now() - inicio) / 60000) + 1;
        return transcurrido >= 1 && transcurrido <= 130 ? transcurrido : null;
    }

    function minutoActual() {
        if (relojDemostracion) {
            if (!reloj) return null;
            if (reloj.finalizado) return 90;
            const pasado = (reloj.pausadoEn ?? Date.now()) - reloj.inicio - (reloj.pausa || 0);
            return Math.max(1, Math.min(90, Math.floor(pasado / (DURACION / 90)) + 1));
        }
        return minutoManual ?? minutoDelRelojReal();
    }

    // En demostración solo se registra con el reloj corriendo o en pausa, nunca después de «Finalizar»
    function sePuedeRegistrar() {
        if (!relojDemostracion) return true;
        return !!reloj && !reloj.finalizado;
    }

    function pintarMinuto() {
        const m = minutoActual();
        const cifra = document.getElementById('minuto-actual');
        const origen = document.getElementById('minuto-origen');
        if (!relojDemostracion) {
            cifra.textContent = m === null ? '—' : m + "'";
            origen.textContent = minutoManual !== null ? 'a mano' : (m === null ? 'sin minuto' : 'reloj real');
            document.getElementById('minuto-real').hidden = minutoManual === null;
            return;
        }
        if (reloj && !reloj.finalizado && !reloj.pausadoEn && m >= 90) {
            reloj.finalizado = true;
            guardarReloj(reloj);
        }
        cifra.textContent = m === null ? "0'" : m + "'";
        origen.textContent = !reloj ? 'Sin iniciar'
            : reloj.finalizado ? 'Final del partido'
            : reloj.pausadoEn ? 'En pausa · ' + (m <= 45 ? '1er tiempo' : '2º tiempo')
            : (m <= 45 ? '1er tiempo' : '2º tiempo');
        document.getElementById('reloj-avance').style.width = ((m || 0) / 90 * 100) + '%';
        document.getElementById('reloj-iniciar').hidden = !!reloj;
        document.getElementById('reloj-pausar').hidden = !reloj || reloj.finalizado;
        document.getElementById('reloj-pausar').innerHTML = reloj && reloj.pausadoEn ? '<span aria-hidden="true">▶</span> Reanudar' : '<span aria-hidden="true">❚❚</span> Pausar';
        document.getElementById('reloj-finalizar').hidden = !reloj || reloj.finalizado;
        document.getElementById('reloj-reiniciar').hidden = !reloj;
        document.getElementById('reloj-partido').classList.toggle('en-juego', !!reloj && !reloj.finalizado && !reloj.pausadoEn);
    }

    if (relojDemostracion) {
        document.getElementById('reloj-iniciar').addEventListener('click', () => {
            reloj = { inicio: Date.now(), pausa: 0, pausadoEn: null, finalizado: false };
            guardarReloj(reloj);
            pintarMinuto();
        });
        document.getElementById('reloj-pausar').addEventListener('click', () => {
            if (!reloj) return;
            if (reloj.pausadoEn) { reloj.pausa += Date.now() - reloj.pausadoEn; reloj.pausadoEn = null; } else { reloj.pausadoEn = Date.now(); }
            guardarReloj(reloj);
            pintarMinuto();
        });
        document.getElementById('reloj-finalizar').addEventListener('click', () => { if (reloj) { reloj.finalizado = true; reloj.pausadoEn = null; guardarReloj(reloj); pintarMinuto(); } });
        document.getElementById('reloj-reiniciar').addEventListener('click', () => { reloj = null; guardarReloj(null); pintarMinuto(); });
    } else {
        const moverMinuto = (paso) => {
            const base = minutoActual() ?? 0;
            minutoManual = Math.min(130, Math.max(1, base + paso));
            pintarMinuto();
        };
        document.getElementById('minuto-menos').addEventListener('click', () => moverMinuto(-1));
        document.getElementById('minuto-mas').addEventListener('click', () => moverMinuto(1));
        document.getElementById('minuto-real').addEventListener('click', () => { minutoManual = null; pintarMinuto(); });
    }

    // --- Marcador ---
    // Goles de cada equipo según los eventos: un gol suma al equipo del jugador; un autogol, al rival
    function golesDe(equipo) {
        return registrados.filter((e) => e.tipo === 'Gol').filter((e) => {
            const jugador = plantel.find((j) => j.id === e.jugador);
            if (!jugador) return false;
            return e.autogol ? jugador.equipo !== equipo : jugador.equipo === equipo;
        }).length;
    }

    // El tablero muestra el marcador guardado (el de «Corregir a mano»)
    function pintarTablero() {
        document.getElementById('rapido-goles-local').textContent = parseInt(document.getElementById('goles-local').value, 10) || 0;
        document.getElementById('rapido-goles-visitante').textContent = parseInt(document.getElementById('goles-visitante').value, 10) || 0;
    }

    // Solo después de registrar o anular un gol en esta pantalla: el marcador pasa a ser la suma de los goles
    function actualizarMarcadorPorGoles() {
        const local = golesDe(localId);
        const visitante = golesDe(visitanteId);
        const campoLocal = document.getElementById('goles-local');
        const campoVisitante = document.getElementById('goles-visitante');
        if (parseInt(campoLocal.value, 10) !== local || parseInt(campoVisitante.value, 10) !== visitante) {
            campoLocal.value = local;
            campoVisitante.value = visitante;
            enviarMarcador();
        }
        pintarTablero();
        revisarMarcador();
    }

    // Si el marcador guardado no suma los goles registrados, solo se avisa; el cierre lo vuelve a revisar
    function revisarMarcador() {
        const aviso = document.getElementById('aviso-marcador');
        const guardadoLocal = parseInt(document.getElementById('goles-local').value, 10) || 0;
        const guardadoVisitante = parseInt(document.getElementById('goles-visitante').value, 10) || 0;
        const local = golesDe(localId);
        const visitante = golesDe(visitanteId);
        const hayGoles = registrados.some((e) => e.tipo === 'Gol');
        const distinto = hayGoles && (guardadoLocal !== local || guardadoVisitante !== visitante);
        aviso.hidden = !distinto;
        if (distinto) {
            aviso.textContent = 'El marcador guardado (' + guardadoLocal + '–' + guardadoVisitante + ') no coincide con los goles registrados ('
                + local + '–' + visitante + '). Revísalo en «Corregir a mano» antes de cerrar.';
        }
    }

    function marcasDe(id) {
        const propios = registrados.filter((e) => e.jugador === id);
        const goles = propios.filter((e) => e.tipo === 'Gol' && !e.autogol).length;
        const amarillas = propios.filter((e) => e.tipo === 'Amarilla').length;
        const roja = propios.some((e) => e.tipo === 'Roja');
        return { goles, amarillas, roja };
    }

    // --- Jugadores ---
    // En la cancha: los que asistieron (HU-036). Abajo: los que no han llegado. Expulsado: roja o dos amarillas.
    function expulsado(j) {
        const m = marcasDe(j.id);
        return m.roja || m.amarillas >= 2;
    }
    function estadoDe(j) {
        if (!j.asistio) return 'ausente';
        return expulsado(j) ? 'expulsado' : 'cancha';
    }

    function chip(jugador, color) {
        const m = marcasDe(jugador.id);
        const est = estadoDe(jugador);
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'flex flex-col items-center gap-1';
        boton.dataset.jugador = jugador.id;
        boton.setAttribute('aria-label', (jugador.numero ?? '') + ' ' + jugador.completo + (jugador.habilitado ? '' : ' (no habilitado)'));
        const camisa = document.createElement('span');
        camisa.className = 'relative grid h-10 w-10 place-items-center rounded-xl text-white font-black italic shadow';
        camisa.style.background = est === 'expulsado' ? '#7f1d1d' : color;
        camisa.style.boxShadow = elegido === jugador.id ? '0 0 0 3px #fff, 0 0 0 6px #ffb020' : '0 0 0 2px rgba(255,255,255,.9)';
        if (!jugador.habilitado) camisa.style.opacity = '.55';
        camisa.textContent = jugador.numero ?? '·';
        const insignia = (texto, fondo, lado) => {
            const i = document.createElement('span');
            i.className = 'absolute grid h-[18px] min-w-[18px] place-items-center rounded-full px-1 text-[10px] font-bold not-italic';
            i.style.cssText += 'top:-6px;' + lado + ':-7px;background:' + fondo + ';color:' + (fondo === '#ffd23a' || fondo === '#ffb020' ? '#0d1220' : '#fff');
            i.textContent = texto;
            camisa.append(i);
        };
        if (jugador.capitan) insignia('C', '#ffb020', 'left');
        if (est === 'expulsado') insignia(m.roja ? 'R' : '2A', '#e11d48', 'right');
        else if (!jugador.habilitado) insignia('!', '#b45309', 'right');
        else if (m.amarillas) insignia('A', '#ffd23a', 'right');
        else if (m.goles) insignia('⚽' + (m.goles > 1 ? m.goles : ''), '#1f5eff', 'right');
        const nombreChip = document.createElement('span');
        nombreChip.className = 'max-w-[88px] truncate rounded-full bg-gray-950/80 px-2 py-0.5 text-[11px] font-semibold text-white';
        nombreChip.textContent = jugador.nombre;
        boton.append(camisa, nombreChip);
        boton.addEventListener('click', () => abrirHoja(jugador.id, boton));
        return boton;
    }

    function pintarCanchas() {
        document.querySelectorAll('[data-cancha-rapida]').forEach((cancha) => {
            const equipo = parseInt(cancha.dataset.canchaRapida, 10);
            const color = cancha.dataset.color;
            cancha.querySelectorAll('[data-jugador]').forEach((el) => el.remove());
            const enJuego = plantel.filter((j) => j.equipo === equipo && estadoDe(j) === 'cancha');
            const portero = enJuego.find((j) => j.numero === 1) || enJuego[enJuego.length - 1];
            const campo = enJuego.filter((j) => j !== portero);
            const porFila = campo.length > 9 ? 4 : 3;
            const filas = [];
            for (let i = 0; i < campo.length; i += porFila) filas.push(campo.slice(i, i + porFila));
            const colocar = (jugador, x, y) => {
                const c = chip(jugador, portero === jugador ? '#ffb020' : color);
                c.style.cssText = 'position:absolute;left:' + x + '%;top:' + y + '%;transform:translate(-50%,-50%)';
                cancha.append(c);
            };
            filas.forEach((fila, i) => {
                const y = filas.length === 1 ? 45 : 70 - i * (52 / Math.max(1, filas.length - 1));
                fila.forEach((jugador, j) => colocar(jugador, (100 * (j + 1)) / (fila.length + 1), y));
            });
            if (portero) colocar(portero, 50, 88);
            const ausentes = document.querySelector('[data-banca-rapida="' + equipo + '"]');
            ausentes.innerHTML = '';
            plantel.filter((j) => j.equipo === equipo && estadoDe(j) === 'ausente').forEach((j) => ausentes.append(chip(j, '#435683')));
            const fuera = document.querySelector('[data-fuera-rapida="' + equipo + '"]');
            fuera.innerHTML = '';
            const expulsados = plantel.filter((j) => j.equipo === equipo && estadoDe(j) === 'expulsado');
            expulsados.forEach((j) => fuera.append(chip(j, '#6b7280')));
            document.querySelector('[data-fuera-titulo="' + equipo + '"]').hidden = expulsados.length === 0;
            const contador = cancha.querySelector('[data-en-cancha]') || (() => {
                const c = document.createElement('span');
                c.dataset.enCancha = '';
                c.className = 'contador-cancha';
                cancha.append(c);
                return c;
            })();
            contador.textContent = enJuego.length === 1 ? '1 jugando' : enJuego.length + ' jugando';
        });
    }

    function jugadorPorId(id) {
        return plantel.find((j) => j.id === id);
    }

    function nombreCorto(j) {
        return (j.numero ?? '') + ' ' + j.nombre;
    }

    let avisoTimer = null;
    function avisar(texto, error) {
        const aviso = document.getElementById('aviso-rapido');
        aviso.textContent = texto;
        aviso.classList.toggle('error', !!error);
        aviso.hidden = false;
        clearTimeout(avisoTimer);
        avisoTimer = setTimeout(() => { aviso.hidden = true; }, 6000);
    }

    function abrirHoja(id, origen) {
        elegido = id;
        disparador = origen || null;
        const jugador = jugadorPorId(id);
        const est = estadoDe(jugador);
        document.getElementById('hoja-nombre').textContent = jugador.completo;
        const dorsal = document.getElementById('hoja-dorsal');
        dorsal.textContent = jugador.numero ?? '·';
        dorsal.style.background = jugador.equipo === localId ? '#c81e3a' : '#1f5eff';
        const m = minutoActual();
        const etiqueta = { cancha: 'Jugando', ausente: 'No ha llegado', expulsado: 'Expulsado' }[est];
        document.getElementById('hoja-minuto').textContent = equipos[jugador.equipo] + ' · ' + etiqueta + (m === null ? '' : ' · minuto ' + m + "'");
        const visibles = {
            cancha: sePuedeRegistrar() ? ['gol', 'amarilla', 'roja', 'autogol', 'capitan', 'no-vino'] : ['capitan', 'no-vino'],
            ausente: jugador.habilitado ? ['si-vino'] : [],
            expulsado: [],
        }[est];
        document.querySelectorAll('#hoja-jugador [data-accion]').forEach((b) => { b.hidden = !visibles.includes(b.dataset.accion); });
        let nota = '';
        if (est === 'expulsado') nota = 'Expulsado: ya no se le registran goles ni tarjetas.';
        else if (!jugador.habilitado) nota = 'No está habilitado para jugar este partido (revisa el motivo en la lista de jugadores, abajo).';
        else if (est === 'cancha' && !sePuedeRegistrar()) nota = reloj && reloj.finalizado ? 'El partido ya terminó: no se registran más goles ni tarjetas.' : 'Inicia el reloj para registrar goles y tarjetas.';
        else if (est === 'cancha' && marcasDe(jugador.id).amarillas === 1) nota = 'Ya tiene una amarilla: la segunda es expulsión.';
        document.getElementById('hoja-nota').textContent = nota;
        document.getElementById('hoja-nota').hidden = nota === '';
        pintarGolesHoja(jugador);
        document.getElementById('hoja-jugador').classList.remove('hidden');
        pintarCanchas();
        document.getElementById('hoja-cerrar').focus();
    }

    function cerrarHoja() {
        elegido = null;
        document.getElementById('hoja-jugador').classList.add('hidden');
        pintarCanchas();
        // Devuelve el foco al jugador que se tocó (el botón se vuelve a dibujar)
        const id = disparador ? disparador.dataset.jugador : null;
        disparador = null;
        const nuevo = id ? document.querySelector('#captura-rapida [data-jugador="' + id + '"]') : null;
        if (nuevo) nuevo.focus();
    }

    document.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape' && !document.getElementById('hoja-jugador').classList.contains('hidden')) {
            cerrarHoja();
        }
    });

    function cambiarAlineacion(jugador, datos) {
        const url = raiz.dataset.urlAlineacion.replace(/\/0$/, '/' + jugador.id);
        encolar('alineacion', url, 'PUT', datos);
        // Mantiene la lista detallada al día
        const fila = document.querySelector('[data-alineacion="' + jugador.id + '"]');
        if (fila && 'asistio' in datos) fila.querySelector('[data-campo="asistio"]').checked = datos.asistio;
        if (fila && datos.es_capitan) fila.querySelector('[data-campo="es_capitan"]').checked = true;
    }

    function registrar(jugador, tipo, autogol) {
        encolar('evento', raiz.dataset.urlEventos, 'POST', { jugador_id: jugador.id, tipo: tipo, minuto: minutoActual(), autogol: !!autogol });
    }

    document.querySelectorAll('#hoja-jugador [data-accion]').forEach((boton) => boton.addEventListener('click', () => {
        const jugador = jugadorPorId(elegido);
        if (!jugador) return;
        const accion = boton.dataset.accion;
        if (accion === 'capitan') {
            plantel.filter((j) => j.equipo === jugador.equipo).forEach((j) => { j.capitan = false; });
            jugador.capitan = true;
            cambiarAlineacion(jugador, { es_capitan: true });
        } else if (accion === 'no-vino') {
            jugador.asistio = false;
            cambiarAlineacion(jugador, { asistio: false });
        } else if (accion === 'si-vino') {
            if (!jugador.habilitado) return;
            jugador.asistio = true;
            cambiarAlineacion(jugador, { asistio: true });
        } else {
            if (estadoDe(jugador) !== 'cancha' || !sePuedeRegistrar()) return;
            if (accion === 'amarilla') {
                // La segunda amarilla es la expulsión: el servidor ya la trata así; no se manda una roja aparte
                const segunda = marcasDe(jugador.id).amarillas >= 1;
                registrar(jugador, 'Amarilla');
                if (segunda) avisar('Segunda amarilla: ' + nombreCorto(jugador) + ' queda expulsado.', true);
            } else if (accion === 'roja') {
                registrar(jugador, 'Roja');
                avisar(nombreCorto(jugador) + ' expulsado.', true);
            } else {
                registrar(jugador, 'Gol', accion === 'autogol');
                actualizarMarcadorPorGoles();
            }
        }
        cerrarHoja();
    }));

    document.getElementById('hoja-cerrar').addEventListener('click', cerrarHoja);

    // Anular un gol del jugador tocado, con motivo (misma ruta de HU-075)
    let golPorAnular = null;
    function pintarGolesHoja(jugador) {
        const goles = registrados.filter((e) => e.jugador === jugador.id && e.tipo === 'Gol');
        const lista = document.getElementById('hoja-goles');
        lista.innerHTML = '';
        goles.forEach((gol) => {
            const li = document.createElement('li');
            const texto = document.createElement('span');
            texto.textContent = (gol.autogol ? 'Autogol' : 'Gol') + (gol.minuto ? ' · ' + gol.minuto + "'" : '');
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'reloj-enlace peligro';
            boton.textContent = gol.id ? 'Anular gol' : 'Guardando…';
            boton.disabled = !gol.id;
            boton.addEventListener('click', () => {
                golPorAnular = gol;
                document.getElementById('form-anular').hidden = false;
                document.getElementById('motivo-anular').focus();
            });
            li.append(texto, boton);
            lista.append(li);
        });
        document.getElementById('hoja-anular').hidden = goles.length === 0;
        document.getElementById('form-anular').hidden = true;
        document.getElementById('error-anular').hidden = true;
        document.getElementById('motivo-anular').value = '';
    }

    document.getElementById('cancelar-anular').addEventListener('click', () => { golPorAnular = null; document.getElementById('form-anular').hidden = true; });
    document.getElementById('form-anular').addEventListener('submit', async (evento) => {
        evento.preventDefault();
        const motivo = document.getElementById('motivo-anular').value.trim();
        const error = document.getElementById('error-anular');
        if (!golPorAnular || !golPorAnular.id) return;
        if (motivo.length < 5) { error.textContent = 'Escribe el motivo (al menos 5 letras).'; error.hidden = false; return; }
        try {
            const url = raiz.dataset.urlEventos + '/' + golPorAnular.id;
            const respuesta = await fetch(url, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ motivo: motivo }),
                redirect: 'manual',
            });
            if (!respuesta.ok && respuesta.type !== 'opaqueredirect') {
                let mensaje = 'No se pudo anular el gol.';
                try { const cuerpo = await respuesta.json(); mensaje = Object.values(cuerpo.errors || {}).flat()[0] || cuerpo.message || mensaje; } catch (e) { /* sin JSON */ }
                error.textContent = mensaje;
                error.hidden = false;
                return;
            }
        } catch (e) {
            error.textContent = 'Sin conexión: inténtalo cuando vuelva la señal.';
            error.hidden = false;
            return;
        }
        const i = registrados.indexOf(golPorAnular);
        if (i >= 0) registrados.splice(i, 1);
        golPorAnular = null;
        actualizarMarcadorPorGoles();
        mostrarEstado('Gol anulado · el marcador se ajustó', 'text-green-400');
        cerrarHoja();
    });


    // Un toque: marca como presentes a los 11 primeros habilitados (no quita a nadie)
    document.querySelectorAll('[data-titulares]').forEach((boton) => boton.addEventListener('click', () => {
        const equipo = parseInt(boton.dataset.titulares, 10);
        plantel.filter((j) => j.equipo === equipo && j.habilitado).slice(0, 11).forEach((jugador) => {
            if (!jugador.asistio) {
                jugador.asistio = true;
                cambiarAlineacion(jugador, { asistio: true });
            }
        });
        pintarCanchas();
    }));

    // Si se corrige la lista detallada, la cancha la sigue
    document.querySelectorAll('[data-alineacion] [data-campo]').forEach((control) => control.addEventListener('change', () => {
        const jugador = jugadorPorId(parseInt(control.closest('[data-alineacion]').dataset.alineacion, 10));
        if (!jugador) return;
        if (control.dataset.campo === 'asistio') jugador.asistio = control.checked;
        if (control.dataset.campo === 'numero_camiseta') jugador.numero = control.value === '' ? null : parseInt(control.value, 10);
        if (control.dataset.campo === 'es_capitan' && control.checked) {
            plantel.filter((j) => j.equipo === jugador.equipo).forEach((j) => { j.capitan = j === jugador; });
        }
        pintarCanchas();
    }));

    pintarMinuto();
    setInterval(pintarMinuto, relojDemostracion ? 1000 : 15000);

    // Al cargar: muestra en pantalla lo que quedó pendiente de una visita anterior y lo intenta enviar
    leerCola().forEach((cambio) => {
        const d = cambio.datos;

        if (cambio.tipo === 'evento' || cambio.tipo === 'incidencia') {
            agregarALista(cambio);
        } else if (cambio.tipo === 'informe') {
            document.getElementById('informe-arbitral').value = d.informe_arbitral === null ? '' : d.informe_arbitral;
        } else if (cambio.tipo === 'marcador') {
            document.getElementById('goles-local').value = d.goles_local;
            document.getElementById('goles-visitante').value = d.goles_visitante;
        } else if (cambio.tipo === 'alineacion') {
            const fila = document.querySelector('[data-alineacion="' + cambio.url.split('/').pop() + '"]');
            if (!fila) {
                return;
            }
            if ('asistio' in d) {
                fila.querySelector('[data-campo="asistio"]').checked = d.asistio;
            }
            if ('numero_camiseta' in d) {
                fila.querySelector('[data-campo="numero_camiseta"]').value = d.numero_camiseta === null ? '' : d.numero_camiseta;
            }
            if (d.es_capitan) {
                fila.querySelector('[data-campo="es_capitan"]').checked = true;
            }
        }
    });

    // La cola guardada puede traer cambios de alineación: se aplican al plantel antes de pintar
    leerCola().filter((c) => c.tipo === 'alineacion').forEach((c) => {
        const jugador = jugadorPorId(parseInt(c.url.split('/').pop(), 10));
        if (!jugador) return;
        if ('asistio' in c.datos) jugador.asistio = c.datos.asistio;
        if ('numero_camiseta' in c.datos) jugador.numero = c.datos.numero_camiseta;
        if (c.datos.es_capitan) plantel.filter((j) => j.equipo === jugador.equipo).forEach((j) => { j.capitan = j === jugador; });
    });
    leerCola().filter((c) => c.tipo === 'evento').forEach((c) => {
        registrados.push({ id: null, clave: c.datos.clave_envio, jugador: c.datos.jugador_id, tipo: c.datos.tipo, autogol: !!c.datos.autogol, minuto: c.datos.minuto ?? null });
    });
    pintarCanchas();
    // Al abrir no se manda nada: el tablero muestra el marcador guardado y, si no suma los goles, solo se avisa
    pintarTablero();
    revisarMarcador();

    reintentar.addEventListener('click', enviar);
    window.addEventListener('online', enviar);
    setInterval(() => {
        if (leerCola().length > 0) {
            enviar();
        }
    }, 30000);
    mostrarEstado();
    enviar();
})();
</script>
@endpush
