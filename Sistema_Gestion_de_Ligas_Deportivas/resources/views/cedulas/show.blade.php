@extends('layouts.admin')

@section('title', 'Cédula arbitral - SGLD')
@section('header', 'Cédula arbitral')

@section('content')
@php
    $nombre = fn ($jugador) => $jugador?->persona ? $jugador->persona->apellidos.', '.$jugador->persona->nombre : 'Sin jugador';
    $equipos = [$partido->equipo_local_id => $partido->local?->nombre, $partido->equipo_visitante_id => $partido->visitante?->nombre];
@endphp

<div class="bg-gray-800 border border-gray-700 rounded-xl p-4 sm:p-6 mx-auto max-w-6xl">
    <h2 class="text-xl font-bold text-white mb-1">{{ $partido->local?->nombre }} vs. {{ $partido->visitante?->nombre }}</h2>
    <p class="text-sm text-gray-400 mb-6">
        Partido {{ $partido->id }} · {{ $partido->fecha_partido?->format('d/m/Y') ?? 'Sin fecha' }}
        {{ $partido->hora_partido ? '· '.substr((string) $partido->hora_partido, 0, 5) : '' }}
        · {{ $partido->cancha?->nombre ?? 'Sin cancha' }}
        · Árbitro: {{ $partido->arbitro?->persona ? $partido->arbitro->persona->nombre.' '.$partido->arbitro->persona->apellidos : 'Sin asignar' }}
    </p>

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

    @if (! $cedula)
        <x-alert type="info" message="El árbitro todavía no abre la cédula de este partido." />

        @if ($puedeAbrir)
            <form method="POST" action="{{ route('cedulas.abrir', $partido) }}" class="my-6">
                @csrf
                <button type="submit" class="w-full sm:w-auto min-h-12 px-6 py-3 text-base font-semibold text-white bg-green-600 hover:bg-green-500 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-400">
                    Abrir cédula
                </button>
            </form>
        @elseif (! $estadoPermitido)
            <p class="text-sm text-gray-400 my-4">La cédula solo se abre cuando el partido está confirmado o en juego. Estado actual: {{ $partido->estado }}.</p>
        @endif

        {{-- Plantilla vigente: la alineación se precarga con ella al abrir la cédula --}}
        <h3 class="text-lg font-semibold text-white mt-6 mb-3">Plantilla vigente</h3>
        <div class="grid gap-6 md:grid-cols-2">
            @foreach ($equipos as $equipoId => $equipoNombre)
                {{-- En bloque y no en línea: Blade empata la forma en línea con el siguiente cierre de bloque --}}
                @php
                    $jugadores = $plantilla?->where('equipo_id', $equipoId) ?? collect();
                @endphp
                <section aria-label="Plantilla de {{ $equipoNombre }}">
                    <h4 class="font-semibold text-gray-200 mb-2">{{ $equipoNombre }}</h4>
                    @if ($jugadores->isNotEmpty())
                        {{-- Ilustración: los primeros 11 de la plantilla en la cancha; no es la alineación real --}}
                        @php
                            $formacion = $jugadores->values()->map(fn ($jugador, $i) => (object) [
                                'jugador' => $jugador, 'jugador_id' => $jugador->id, 'numero_camiseta' => $jugador->dorsal,
                                'asistio' => $i < 11, 'es_capitan' => false,
                            ]);
                        @endphp
                        <x-panel.cancha-alineacion class="mb-2" :equipo="$equipoNombre" :filas="$formacion" :color="$loop->first ? '#c81e3a' : '#1f5eff'" />
                        <p class="mb-4 text-xs text-gray-400">Ilustrativa: muestra la plantilla en la cancha. La alineación real la marca el árbitro al abrir la cédula.</p>
                    @endif
                    @if ($jugadores->isEmpty())
                        <p class="text-sm text-gray-400">El equipo no tiene jugadores en su plantilla.</p>
                    @else
                        <ul class="divide-y divide-gray-700 text-sm">
                            @foreach ($jugadores as $jugador)
                                <li class="flex items-center justify-between py-2 gap-3 text-white">
                                    <span><span class="inline-block w-8 text-gray-400">{{ $jugador->dorsal ?? '—' }}</span>{{ $nombre($jugador) }}</span>
                                    @if ($jugador->estado_elegibilidad !== 'Activo')
                                        <span class="text-xs text-amber-400">{{ $jugador->estado_elegibilidad }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        </div>
    @else
        @if ($cedula->estaCerrada())
            <x-alert type="info" message="La cédula está cerrada: solo se consulta." />
            {{-- HU-069: cédula oficial en PDF para imprimir o enviar --}}
            {{-- Solo cuando el resultado ya fue validado: una cédula cerrada sin validar no es oficial (HU-040) --}}
            @if ($cedula->esOficial())
            @can('descargarOficial', [App\Models\CedulaArbitral::class, $partido])
                <p class="mb-6"><a href="{{ route('documentos.cedula', $partido) }}" class="inline-flex min-h-11 items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white hover:bg-blue-500">Descargar cédula oficial (PDF)</a></p>
            @endcan
            @endif
        @elseif (! $estadoPermitido)
            <x-alert type="info" message="El partido no está confirmado ni en juego: la cédula solo se consulta." />
        @endif

        <dl class="grid grid-cols-2 gap-4 text-center mb-8">
            <div class="bg-gray-900 rounded-lg p-4">
                <dt class="text-sm text-gray-400">{{ $partido->local?->nombre }}</dt>
                <dd class="text-4xl font-bold text-white">{{ $cedula->goles_local }}</dd>
            </div>
            <div class="bg-gray-900 rounded-lg p-4">
                <dt class="text-sm text-gray-400">{{ $partido->visitante?->nombre }}</dt>
                <dd class="text-4xl font-bold text-white">{{ $cedula->goles_visitante }}</dd>
            </div>
        </dl>

        <h3 class="text-lg font-semibold text-white mb-3">Alineaciones</h3>
        <div class="grid gap-6 md:grid-cols-2 mb-8">
            @foreach ($equipos as $equipoId => $equipoNombre)
                @php($filas = $cedula->alineaciones->where('equipo_id', $equipoId))
                <section aria-label="Alineación de {{ $equipoNombre }}">
                    <h4 class="font-semibold text-gray-200 mb-2">{{ $equipoNombre }}</h4>
                    @if ($filas->isNotEmpty())
                        <x-panel.cancha-alineacion class="mb-4" :equipo="$equipoNombre" :filas="$filas" :color="$loop->first ? '#c81e3a' : '#1f5eff'" />
                    @endif
                    @if ($filas->isEmpty())
                        {{-- La alineación se toma de la plantilla al abrir la cédula; si quedó vacía, no se registró --}}
                        <p class="text-sm text-gray-400">No se registró la alineación de este equipo.</p>
                    @else
                        <ul class="divide-y divide-gray-700 text-sm">
                            @foreach ($filas as $fila)
                                <li class="flex items-center justify-between py-2 gap-3">
                                    <span class="text-white">
                                        <span class="inline-block w-8 text-gray-400">{{ $fila->numero_camiseta ?? '—' }}</span>
                                        {{ $nombre($fila->jugador) }}
                                        @if ($fila->es_capitan)
                                            <span class="ml-1 text-xs font-bold text-amber-400" title="Capitán">(C)<span class="sr-only"> capitán</span></span>
                                        @endif
                                    </span>
                                    <span class="{{ $fila->asistio ? 'text-green-400' : 'text-gray-500' }}">{{ $fila->asistio ? 'Asistió' : 'Sin marcar' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        </div>

        <h3 class="text-lg font-semibold text-white mb-3">Goles y tarjetas</h3>
        @if ($cedula->eventos->isEmpty())
            <p class="text-sm text-gray-400 mb-8">Todavía no hay goles ni tarjetas.</p>
        @else
            <ul class="divide-y divide-gray-700 text-sm mb-8">
                @foreach ($cedula->eventos as $evento)
                    <li class="py-2 text-white">
                        <span class="inline-block w-12 text-gray-400">{{ $evento->minuto !== null ? $evento->minuto."'" : '—' }}</span>
                        {{ $evento->tipo }}{{ $evento->autogol ? ' (autogol)' : '' }} · {{ $nombre($evento->jugador) }}
                        @if ($evento->jugador && isset($equipos[$evento->jugador->equipo_id]))
                            <span class="text-gray-400">· {{ $equipos[$evento->jugador->equipo_id] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <h3 class="text-lg font-semibold text-white mb-3">Incidencias</h3>
        @if ($cedula->incidencias->isEmpty())
            <p class="text-sm text-gray-400">Sin incidencias.</p>
        @else
            <ul class="divide-y divide-gray-700 text-sm">
                @foreach ($cedula->incidencias as $incidencia)
                    <li class="py-2 text-white">
                        <span class="inline-block w-12 text-gray-400">{{ $incidencia->minuto !== null ? $incidencia->minuto."'" : '—' }}</span>
                        {{ $incidencia->descripcion }}
                        @if ($incidencia->equipo)
                            <span class="text-gray-400">· {{ $incidencia->equipo->nombre }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- HU-075: reporte arbitral y firmas de los capitanes --}}
        <h3 class="text-lg font-semibold text-white mt-8 mb-3">Reporte arbitral</h3>
        <p class="text-sm text-gray-300 whitespace-pre-line">{{ $cedula->informe_arbitral ?? 'Sin reporte.' }}</p>

        <h3 class="text-lg font-semibold text-white mt-8 mb-3">Firmas de los capitanes</h3>
        {{-- Respuesta 50 del PO: la cédula en papel se cierra con su escaneo firmado en lugar de las firmas digitales --}}
        @if ($cedula->esDePapel() && $cedula->cedula_papel_ruta)
            <p class="text-sm text-gray-300 mb-3">Las firmas están en la cédula en papel: <a href="{{ route('cedulas.fisica.escaneo', $partido) }}" class="text-green-400 underline">ver el escaneo de la cédula firmada</a>.</p>
        @endif
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach (['local' => $partido->local?->nombre, 'visitante' => $partido->visitante?->nombre] as $lado => $equipoNombre)
                <div>
                    <p class="text-sm text-gray-400 mb-1">{{ $equipoNombre }}</p>
                    @if (! empty($firmas[$lado]))
                        <img src="{{ route('cedulas.firma', [$partido, $lado]) }}" alt="Firma del capitán de {{ $equipoNombre }}" class="bg-white rounded-lg max-h-32">
                    @else
                        <p class="text-sm text-gray-500">Sin firma.</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
