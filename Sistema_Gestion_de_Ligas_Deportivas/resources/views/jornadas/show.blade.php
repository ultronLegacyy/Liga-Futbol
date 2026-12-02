@extends('layouts.admin')

@section('title', 'Jornada '.$jornada->numero_jornada.' - '.$grupo->nombre.' - SGLD')
@section('header', 'Programación de Partidos')

@section('content')
<div class="space-y-6">
    {{-- Encabezado principal --}}
    <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-4">
            <div>
                <div class="flex items-center gap-3">
                    <h2 class="text-2xl font-bold text-white">Jornada {{ $jornada->numero_jornada }}</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-500/20 text-blue-400 border border-blue-500/30">
                        {{ $grupo->nombre }}
                    </span>
                    @php
                        $estadoJornadaConfig = match($jornada->estado) {
                            'borrador' => ['variant' => 'default', 'label' => 'Borrador'],
                            'en_revision' => ['variant' => 'warning', 'label' => 'En Revisión'],
                            'aprobada' => ['variant' => 'info', 'label' => 'Aprobada'],
                            'publicada' => ['variant' => 'success', 'label' => 'Publicada Oficial'],
                            default => ['variant' => 'default', 'label' => ucfirst((string) $jornada->estado)],
                        };
                    @endphp
                    <x-badge :variant="$estadoJornadaConfig['variant']">{{ $estadoJornadaConfig['label'] }}</x-badge>
                    @if ($jornada->esGeneradaAutomaticamente())
                        <x-badge variant="info">Generada automáticamente</x-badge>
                    @endif
                </div>
                <p class="text-sm text-gray-400 mt-1">
                    {{ $grupo->categoria->nombre }} · {{ $grupo->temporada->nombre }} · Rama {{ $grupo->categoria->rama ?? 'N/A' }}
                </p>
                <p class="text-xs text-gray-500 mt-1">
                    Periodo: {{ \Carbon\Carbon::parse($jornada->fecha_inicio)->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($jornada->fecha_fin)->format('d/m/Y') }}
                </p>
                @if ($jornada->aprobado_por_id)
                    <p class="text-xs text-indigo-300 mt-1">
                        Aprobada por: <span class="font-semibold">{{ $jornada->aprobadoPor->name ?? 'Administrador General' }}</span>
                        @if ($jornada->fecha_aprobacion)
                            el {{ \Carbon\Carbon::parse($jornada->fecha_aprobacion)->format('d/m/Y H:i') }} hrs
                        @endif
                    </p>
                @endif
                @if ($jornada->fecha_publicacion)
                    <p class="text-xs text-green-400 mt-0.5">
                        Publicada oficialmente el {{ \Carbon\Carbon::parse($jornada->fecha_publicacion)->format('d/m/Y H:i') }} hrs
                    </p>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('grupos.jornadas.index', $grupo) }}" class="text-gray-400 hover:text-white focus:outline-none focus:ring-2 focus:ring-gray-400 rounded text-sm px-3 py-2">
                    Volver a jornadas
                </a>

                {{-- Flujo de publicación semanal (HU-030 / SCRUM-199 / SCRUM-201) --}}
                @if ($jornada->esBorrador())
                    @can('enviarRevision', $jornada)
                        <form action="{{ route('jornadas.enviar-revision', $jornada) }}" method="POST" class="inline">
                            @csrf
                            <button
                                type="submit"
                                class="px-3 py-2 bg-amber-600/90 hover:bg-amber-600 text-white text-sm font-medium rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-400 transition"
                                @disabled($jornada->partidos->isEmpty())
                                title="{{ $jornada->partidos->isEmpty() ? 'Agrega partidos antes de enviar a revisión' : 'Enviar programación a revisión' }}"
                            >
                                Enviar a Revisión
                            </button>
                        </form>
                    @endcan
                @elseif ($jornada->esEnRevision())
                    @can('aprobar', $jornada)
                        <form action="{{ route('jornadas.aprobar', $jornada) }}" method="POST" class="inline">
                            @csrf
                            <button
                                type="submit"
                                class="px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-400 transition"
                            >
                                Aprobar Programación
                            </button>
                        </form>
                    @endcan
                @elseif ($jornada->esAprobada())
                    @can('publicar', $jornada)
                        <form action="{{ route('jornadas.publicar', $jornada) }}" method="POST" class="inline" onsubmit="return confirm('¿Confirmas la publicación oficial de la jornada? Todos los partidos pasarán a estado programado.');">
                            @csrf
                            <button
                                type="submit"
                                class="px-3 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-medium rounded-lg focus:outline-none focus:ring-2 focus:ring-green-400 transition"
                                @disabled(! empty($conflictos))
                                title="{{ ! empty($conflictos) ? 'No se puede publicar debido a conflictos existentes' : 'Publicar programación oficial' }}"
                            >
                                Publicar Programación
                            </button>
                        </form>
                    @endcan
                @endif

                @can('update', $jornada)
                    <a href="{{ route('jornadas.edit', $jornada) }}" class="px-3 py-2 bg-yellow-600/80 hover:bg-yellow-600 text-white text-sm font-medium rounded-lg focus:outline-none focus:ring-2 focus:ring-yellow-400 transition">
                        Editar Jornada
                    </a>
                @endcan
            </div>
        </div>

        @if (session('success'))
            <div class="mt-4">
                <x-alert type="success" :message="session('success')" />
            </div>
        @endif

        @if (session('error'))
            <div class="mt-4">
                <x-alert type="error" :message="session('error')" />
            </div>
        @endif

        {{-- Alerta de errores de validacion o rechazo (HU-030, HU-036) --}}
        @if ($errors->any())
            <div class="mt-4">
                <x-alert type="error" :message="$errors->first()" />
            </div>
        @endif

        {{-- Alerta y explicación estructurada de conflictos de programación --}}
        @if (! empty($conflictosDetallados) || ! empty($conflictos) || session('programacion_conflictos'))
            @php
                $listaConflictosDetallados = session('programacion_conflictos')
                    ?: ($conflictosDetallados ?? []);
            @endphp
            <div class="mt-4 bg-red-950/40 border border-red-600/50 rounded-xl p-4 space-y-3">
                <div class="flex items-start gap-3">
                    <div class="flex-shrink-0 text-red-400 font-bold text-base mt-0.5">!</div>
                    <div class="space-y-1 flex-1">
                        <h4 class="text-sm font-bold text-red-200">Conflictos y déficits de programación detectados:</h4>
                        <p class="text-xs text-red-300">Detalle por regla de origen, causa específica y acción sugerida para resolverlos:</p>
                        @if (! empty($listaConflictosDetallados))
                            <div class="space-y-2 mt-2">
                                @foreach ($listaConflictosDetallados as $detalle)
                                    <div class="rounded-lg border {{ ($detalle['severidad'] ?? 'bloqueante') === 'advertencia' ? 'border-amber-500/40 bg-amber-950/30' : 'border-red-500/40 bg-gray-900/70' }} p-3 text-xs space-y-1">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="font-semibold text-white">{{ $detalle['enfrentamiento'] ?? 'Jornada' }}</span>
                                            <span class="px-2 py-0.5 rounded bg-red-500/20 text-red-200 font-medium">{{ $detalle['regla_origen'] ?? 'Regla de programación' }}</span>
                                        </div>
                                        <p class="text-gray-200"><strong>Causa:</strong> {{ $detalle['causa'] ?? ($detalle['mensaje'] ?? '') }}</p>
                                        @if (! empty($detalle['sugerencia']))
                                            <p class="text-emerald-300"><strong>Sugerencia:</strong> {{ $detalle['sugerencia'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <ul class="list-disc list-inside text-xs text-red-300 space-y-0.5 mt-2">
                                @foreach ($conflictos as $conflicto)
                                    <li>{{ $conflicto }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- Tarjeta de descanso de la jornada (HU-028 / RF-06.2 / SCRUM-159) --}}
    <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 sm:p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h3 class="text-lg font-semibold text-white flex items-center gap-2">
                    <span>Equipo en descanso</span>
                    @if ($grupo->tieneEquiposImpares())
                        <x-badge variant="warning">Grupo impar ({{ $equipos->count() }} equipos)</x-badge>
                    @endif
                </h3>
                <p class="text-xs text-gray-400 mt-1">
                    En grupos impares, cada jornada un equipo descansa y no debe tener partidos programados (RF-06.2).
                </p>
                <div class="mt-2">
                    @if ($jornada->equipoDescanso)
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-gray-300">Descansa esta jornada:</span>
                            <span class="px-3 py-1 rounded-md text-sm font-bold bg-green-500/20 text-green-300 border border-green-500/40">
                                {{ $jornada->equipoDescanso->nombre }}
                            </span>
                        </div>
                    @else
                        <span class="inline-flex items-center px-3 py-1 rounded-md text-sm bg-gray-700/60 text-gray-300 border border-gray-600">
                            Ningún equipo descansa en esta jornada
                        </span>
                    @endif
                </div>
            </div>

            @can('update', $jornada)
                <form action="{{ route('jornadas.descanso.update', $jornada) }}" method="POST" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <label for="descanso_equipo_id" class="sr-only">Seleccionar equipo en descanso</label>
                    <select
                        name="equipo_descanso_id"
                        id="descanso_equipo_id"
                        class="rounded-lg bg-gray-900 border border-gray-600 text-white text-sm p-2.5 focus:outline-none focus:ring-2 focus:ring-green-400"
                    >
                        <option value="">-- Sin descanso --</option>
                        @foreach ($equipos as $equipo)
                            <option value="{{ $equipo->id }}" @selected($jornada->equipo_descanso_id == $equipo->id)>
                                {{ $equipo->nombre }}
                            </option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400 transition whitespace-nowrap">
                        Actualizar descanso
                    </button>
                </form>
            @endcan
        </div>
    </div>

    {{-- Listado de partidos (IU-16 / SCRUM-156) --}}
    <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 sm:p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4">
            <div>
                <h3 class="text-lg font-bold text-white">Partidos programados (IU-16)</h3>
                <p class="text-xs text-gray-400">Asignación manual de local, visitante, cancha, fecha, hora y árbitro.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($jornada->partidos->isEmpty())
                    @can('update', $jornada)
                        <form action="{{ route('jornadas.generar-partidos', $jornada) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-medium text-sm rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-400 transition">
                                Generar partidos automáticamente (HU-032)
                            </button>
                        </form>
                    @endcan
                @elseif ($jornada->esBorrador())
                    @can('update', $jornada)
                        <form action="{{ route('jornadas.asignar-horarios', $jornada) }}" method="POST" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="horarios_texto" value="{{ implode(',', $horariosDefecto ?? ['09:00', '11:00', '13:00', '15:00']) }}">
                            <label class="flex items-center gap-1.5 text-xs text-gray-300 cursor-pointer">
                                <input type="checkbox" name="reemplazar_existentes" value="1" class="rounded bg-gray-900 border-gray-600 text-cyan-500 focus:ring-cyan-400">
                                <span>Reasignar todos</span>
                            </label>
                            <button type="submit" class="px-3 py-2 bg-cyan-600 hover:bg-cyan-700 text-white font-medium text-sm rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-400 transition">
                                Auto-asignar canchas y horarios
                            </button>
                        </form>
                    @endcan
                @endif

                @can('create', [App\Models\Partido::class, $jornada])
                    <a href="{{ route('jornadas.partidos.create', $jornada) }}" class="px-4 py-2 bg-green-600 text-white font-medium text-sm rounded-lg hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-400 transition">
                        + Programar partido
                    </a>
                @endcan
            </div>
        </div>

        <x-table caption="Partidos programados de la jornada">
            <thead class="bg-gray-700/50 text-gray-200 uppercase text-xs">
                <tr>
                    <th scope="col" class="px-4 py-3 text-left">Partido</th>
                    <th scope="col" class="px-4 py-3 text-left">Fecha y Hora</th>
                    <th scope="col" class="px-4 py-3 text-left">Cancha</th>
                    <th scope="col" class="px-4 py-3 text-left">Árbitro</th>
                    <th scope="col" class="px-4 py-3 text-center">Estado</th>
                    <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-700">
                @forelse ($jornada->partidos as $partido)
                    <tr>
                        <td class="px-4 py-3 font-semibold text-white">
                            <div class="flex items-center gap-2">
                                <span class="text-green-400">{{ $partido->local->nombre ?? 'Local' }}</span>
                                <span class="text-xs text-gray-400">vs</span>
                                <span class="text-blue-400">{{ $partido->visitante->nombre ?? 'Visitante' }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-300 whitespace-nowrap">
                            <div>{{ $partido->fecha_partido ? \Carbon\Carbon::parse($partido->fecha_partido)->format('d/m/Y') : 'Sin fecha' }}</div>
                            <div class="text-xs text-gray-400">
                                @if ($partido->hora_partido)
                                    {{ \Carbon\Carbon::parse($partido->hora_partido)->format('H:i') }} hrs
                                @else
                                    Sin hora
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-300">
                            <div>{{ $partido->cancha?->nombre ?? 'Sin cancha asignada' }}</div>
                            <div class="text-xs text-gray-500">{{ $partido->cancha?->direccion_ubicacion ?? 'Sin dirección' }}</div>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-300">
                            {{ $partido->arbitro->persona->nombre_completo ?? 'Árbitro #'.$partido->arbitro_id }}
                        </td>
                        <td class="px-4 py-3 text-center">
                            @php
                                $estadoPartidoVariant = match($partido->estado) {
                                    'confirmado' => 'success',
                                    'cancelado' => 'danger',
                                    'suspendido', 'en juego' => 'warning',
                                    'programado', 'reprogramado' => 'info',
                                    default => 'default',
                                };
                            @endphp
                            <x-badge :variant="$estadoPartidoVariant">{{ $partido->estado }}</x-badge>
                        </td>
                        <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap text-sm">
                            <a href="{{ route('partidos.show', $partido) }}" class="text-blue-400 hover:underline focus:outline-none focus:ring-2 focus:ring-blue-400 rounded">
                                Ver
                            </a>

                            <a href="{{ route('partidos.historial', $partido) }}" class="text-indigo-400 hover:underline focus:outline-none focus:ring-2 focus:ring-indigo-400 rounded" title="Bitácora de cambios y reprogramaciones">
                                Historial
                            </a>

                            @can('reprogramar', $partido)
                                <a href="{{ route('partidos.reprogramar', $partido) }}" class="text-purple-400 hover:underline focus:outline-none focus:ring-2 focus:ring-purple-400 rounded">
                                    Reprogramar
                                </a>
                            @endcan

                            @can('update', $partido)
                                <a href="{{ route('partidos.edit', $partido) }}" class="text-yellow-400 hover:underline focus:outline-none focus:ring-2 focus:ring-yellow-400 rounded">
                                    Editar
                                </a>
                            @endcan

                            @if ($partido->esEliminable() && Auth::user()?->can('delete', $partido))
                                <form action="{{ route('partidos.destroy', $partido) }}" method="POST" class="inline" onsubmit="return confirm('¿Deseas eliminar este partido en borrador?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-400 hover:underline focus:outline-none focus:ring-2 focus:ring-red-400 rounded">
                                        Eliminar
                                    </button>
                                </form>
                            @else
                                <span class="text-xs text-gray-500 italic" title="Historial oficial protegido contra eliminación">
                                    Historial protegido
                                </span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-400">
                            No hay partidos programados en esta jornada todavía.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </x-table>
    </div>

    {{-- Ajuste manual entre partidos del borrador (HU-034 / RF-07.4) --}}
    @if ($jornada->esBorrador() && $jornada->partidos->isNotEmpty())
        @can('ajustarBorrador', $jornada)
            @php
                $operacionOld = is_string(old('operacion')) ? old('operacion') : 'intercambiar_horarios';
                $tipoDestinoOld = is_string(old('tipo_destino')) ? old('tipo_destino') : 'partido';
                $campoAjuste = 'w-full rounded-lg bg-gray-900 border text-white p-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400';
            @endphp
            <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 sm:p-6 space-y-4">
                <div>
                    <h3 class="text-lg font-bold text-white">Ajuste manual del borrador entre partidos (HU-034 / RF-07.4)</h3>
                    <p class="text-xs text-gray-400">
                        Intercambia canchas y horarios entre dos partidos en borrador, o reorganiza enfrentamientos entre partidos y el equipo en descanso registrando quién realiza el ajuste y por qué.
                    </p>
                </div>

                @if ($errors->hasAny(['operacion', 'partido_origen_id', 'lado_origen', 'tipo_destino', 'partido_destino_id', 'lado_destino', 'motivo', 'cancha_id', 'equipo_local_id', 'arbitro_id']))
                    <div class="bg-red-900/40 border border-red-500 rounded-lg p-3 text-sm text-red-200 space-y-1">
                        <p class="font-semibold text-red-300">No se pudo aplicar el ajuste manual:</p>
                        <ul class="list-disc list-inside space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('jornadas.ajustar-borrador', $jornada) }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div>
                            <label for="operacion-ajuste" class="block text-xs font-medium text-gray-300 mb-1">Tipo de ajuste</label>
                            <select id="operacion-ajuste" name="operacion" class="{{ $campoAjuste }} border-gray-600">
                                <option value="intercambiar_horarios" @selected($operacionOld === 'intercambiar_horarios')>Intercambiar cancha / fecha / hora entre partidos</option>
                                <option value="intercambiar_equipos" @selected($operacionOld === 'intercambiar_equipos')>Intercambiar equipos (enfrentamientos)</option>
                            </select>
                        </div>

                        <div>
                            <label for="partido-origen-ajuste" class="block text-xs font-medium text-gray-300 mb-1">Partido origen</label>
                            <select id="partido-origen-ajuste" name="partido_origen_id" required class="{{ $campoAjuste }} border-gray-600">
                                <option value="">Selecciona partido origen</option>
                                @foreach ($jornada->partidos->where('estado', \App\Models\Partido::ESTADO_BORRADOR) as $p)
                                    <option value="{{ $p->id }}" @selected(old('partido_origen_id') == $p->id)>
                                        {{ $p->local->nombre ?? 'Local' }} vs {{ $p->visitante->nombre ?? 'Visitante' }}
                                        ({{ $p->cancha->nombre ?? 'Sin cancha' }} · {{ $p->hora_partido ? \Carbon\Carbon::parse($p->hora_partido)->format('H:i') : 'Sin hora' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div id="bloque-lado-origen" class="{{ $operacionOld === 'intercambiar_equipos' ? '' : 'hidden' }}">
                            <label for="lado-origen-ajuste" class="block text-xs font-medium text-gray-300 mb-1">Equipo de origen a mover</label>
                            <select id="lado-origen-ajuste" name="lado_origen" class="{{ $campoAjuste }} border-gray-600">
                                <option value="local" @selected(old('lado_origen', 'local') === 'local')>Equipo Local</option>
                                <option value="visitante" @selected(old('lado_origen') === 'visitante')>Equipo Visitante</option>
                            </select>
                        </div>

                        <div id="bloque-tipo-destino" class="{{ $operacionOld === 'intercambiar_equipos' ? '' : 'hidden' }}">
                            <label for="tipo-destino-ajuste" class="block text-xs font-medium text-gray-300 mb-1">Intercambiar con</label>
                            <select id="tipo-destino-ajuste" name="tipo_destino" class="{{ $campoAjuste }} border-gray-600">
                                <option value="partido" @selected($tipoDestinoOld === 'partido')>Otro partido del borrador</option>
                                @if ($jornada->equipoDescanso)
                                    <option value="descanso" @selected($tipoDestinoOld === 'descanso')>Equipo en descanso ({{ $jornada->equipoDescanso->nombre }})</option>
                                @endif
                            </select>
                        </div>

                        <div id="bloque-partido-destino" class="{{ ($operacionOld === 'intercambiar_horarios' || $tipoDestinoOld === 'partido') ? '' : 'hidden' }}">
                            <label for="partido-destino-ajuste" class="block text-xs font-medium text-gray-300 mb-1">Partido destino</label>
                            <select id="partido-destino-ajuste" name="partido_destino_id" class="{{ $campoAjuste }} border-gray-600">
                                <option value="">Selecciona partido destino</option>
                                @foreach ($jornada->partidos->where('estado', \App\Models\Partido::ESTADO_BORRADOR) as $p)
                                    <option value="{{ $p->id }}" @selected(old('partido_destino_id') == $p->id)>
                                        {{ $p->local->nombre ?? 'Local' }} vs {{ $p->visitante->nombre ?? 'Visitante' }}
                                        ({{ $p->cancha->nombre ?? 'Sin cancha' }} · {{ $p->hora_partido ? \Carbon\Carbon::parse($p->hora_partido)->format('H:i') : 'Sin hora' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div id="bloque-lado-destino" class="{{ ($operacionOld === 'intercambiar_equipos' && $tipoDestinoOld === 'partido') ? '' : 'hidden' }}">
                            <label for="lado-destino-ajuste" class="block text-xs font-medium text-gray-300 mb-1">Equipo de destino a mover</label>
                            <select id="lado-destino-ajuste" name="lado_destino" class="{{ $campoAjuste }} border-gray-600">
                                <option value="local" @selected(old('lado_destino', 'local') === 'local')>Equipo Local</option>
                                <option value="visitante" @selected(old('lado_destino') === 'visitante')>Equipo Visitante</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="motivo-ajuste-borrador" class="block text-xs font-medium text-gray-300 mb-1">
                            Motivo del ajuste manual (Obligatorio, mínimo 10 caracteres)
                        </label>
                        <textarea
                            id="motivo-ajuste-borrador"
                            name="motivo"
                            rows="2"
                            required
                            minlength="10"
                            maxlength="1000"
                            placeholder="Ej. Ajuste por petición de horario escolar / mantenimiento preventivo de cancha..."
                            class="{{ $campoAjuste }} border-gray-600"
                        >{{ is_string(old('motivo')) ? old('motivo') : '' }}</textarea>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-400 transition">
                            Aplicar ajuste manual al borrador
                        </button>
                    </div>
                </form>
            </div>

            <script>
                (function () {
                    const op = document.getElementById('operacion-ajuste');
                    const tipoDest = document.getElementById('tipo-destino-ajuste');
                    const bLadoOrig = document.getElementById('bloque-lado-origen');
                    const bTipoDest = document.getElementById('bloque-tipo-destino');
                    const bPartDest = document.getElementById('bloque-partido-destino');
                    const bLadoDest = document.getElementById('bloque-lado-destino');
                    if (!op || !tipoDest) return;

                    function syncAjusteCampos() {
                        const esEquipos = op.value === 'intercambiar_equipos';
                        const esDescanso = esEquipos && tipoDest.value === 'descanso';
                        bLadoOrig.classList.toggle('hidden', !esEquipos);
                        bTipoDest.classList.toggle('hidden', !esEquipos);
                        bPartDest.classList.toggle('hidden', esDescanso);
                        bLadoDest.classList.toggle('hidden', !esEquipos || esDescanso);
                    }

                    op.addEventListener('change', syncAjusteCampos);
                    tipoDest.addEventListener('change', syncAjusteCampos);
                    syncAjusteCampos();
                })();
            </script>
        @endcan
    @endif

    {{-- Historial de ajustes manuales al borrador (HU-034 / RF-07.4) --}}
    @if ($jornada->esGeneradaAutomaticamente() || $jornada->ajustesProgramacion->isNotEmpty())
        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 sm:p-6 space-y-4">
            <div>
                <h3 class="text-lg font-bold text-white">Historial de ajustes manuales del borrador (HU-034)</h3>
                <p class="text-xs text-gray-400">
                    Trazabilidad de quién ajustó manualmente la programación generada y por qué motivo.
                </p>
            </div>

            @if ($jornada->ajustesProgramacion->isEmpty())
                <div class="bg-gray-900/50 border border-gray-700 rounded-xl p-6 text-center text-sm text-gray-400">
                    Sin ajustes manuales registrados en esta jornada.
                </div>
            @else
                <x-table caption="Historial de ajustes manuales de la jornada">
                    <thead class="bg-gray-700/50 text-gray-200 uppercase text-xs">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Fecha Registro</th>
                            <th scope="col" class="px-4 py-3 text-left">Usuario</th>
                            <th scope="col" class="px-4 py-3 text-left">Tipo</th>
                            <th scope="col" class="px-4 py-3 text-left">Cambio Realizado</th>
                            <th scope="col" class="px-4 py-3 text-left">Motivo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-700">
                        @foreach ($jornada->ajustesProgramacion as $ajuste)
                            <tr class="hover:bg-gray-750">
                                <td class="px-4 py-3 text-sm text-gray-300 whitespace-nowrap">
                                    <div>{{ $ajuste->created_at->format('d/m/Y') }}</div>
                                    <div class="text-xs text-gray-500">{{ $ajuste->created_at->format('H:i:s') }} hrs</div>
                                </td>
                                <td class="px-4 py-3 text-sm text-white font-medium whitespace-nowrap">
                                    {{ $ajuste->usuario->name ?? 'Usuario #'.$ajuste->usuario_id }}
                                </td>
                                <td class="px-4 py-3 text-sm whitespace-nowrap">
                                    <x-badge variant="info">{{ $ajuste->etiquetaTipo() }}</x-badge>
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-300 space-y-1">
                                    @if ($ajuste->equipo_local_anterior_id !== $ajuste->equipo_local_nuevo_id || $ajuste->equipo_visitante_anterior_id !== $ajuste->equipo_visitante_nuevo_id)
                                        <div>
                                            <span class="text-gray-400 line-through">{{ $ajuste->equipoLocalAnterior->nombre ?? 'Local' }} vs {{ $ajuste->equipoVisitanteAnterior->nombre ?? 'Visitante' }}</span>
                                            <span class="mx-1">&rarr;</span>
                                            <span class="text-green-400 font-medium">{{ $ajuste->equipoLocalNuevo->nombre ?? 'Local' }} vs {{ $ajuste->equipoVisitanteNuevo->nombre ?? 'Visitante' }}</span>
                                        </div>
                                    @else
                                        <div class="text-gray-400">{{ $ajuste->equipoLocalNuevo->nombre ?? 'Local' }} vs {{ $ajuste->equipoVisitanteNuevo->nombre ?? 'Visitante' }}</div>
                                    @endif

                                    @if ($ajuste->cancha_anterior_id !== $ajuste->cancha_nueva_id)
                                        <div>
                                            Cancha: <span class="text-gray-400 line-through">{{ $ajuste->canchaAnterior->nombre ?? 'Sin cancha' }}</span>
                                            &rarr; <span class="text-green-400 font-medium">{{ $ajuste->canchaNueva->nombre ?? 'Sin cancha' }}</span>
                                        </div>
                                    @endif

                                    @if ($ajuste->fecha_anterior !== $ajuste->fecha_nueva || $ajuste->hora_anterior !== $ajuste->hora_nueva)
                                        <div>
                                            Horario: <span class="text-gray-400 line-through">{{ $ajuste->fecha_anterior ? \Carbon\Carbon::parse($ajuste->fecha_anterior)->format('d/m/Y') : '-' }} {{ $ajuste->hora_anterior ? \Carbon\Carbon::parse($ajuste->hora_anterior)->format('H:i') : '' }}</span>
                                            &rarr; <span class="text-green-400 font-medium">{{ $ajuste->fecha_nueva ? \Carbon\Carbon::parse($ajuste->fecha_nueva)->format('d/m/Y') : '-' }} {{ $ajuste->hora_nueva ? \Carbon\Carbon::parse($ajuste->hora_nueva)->format('H:i') : '' }}</span>
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-200 max-w-xs break-words italic">
                                    "{{ $ajuste->motivo }}"
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-table>
            @endif
        </div>
    @endif
</div>
@endsection
