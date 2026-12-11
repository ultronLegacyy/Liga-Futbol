@extends('layouts.admin')

@section('title', 'Reglas de temporada - SGLD')
@section('header', 'Reglas de la Temporada')

@section('content')
<div class="bg-gray-800 border border-gray-700 rounded-xl p-6 max-w-5xl">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h2 class="text-xl font-bold text-white">{{ $temporada->nombre }}</h2>
            <p class="text-sm text-gray-400">Historial de reglas versionadas</p>
        </div>
        <a href="{{ route('temporadas.show', $temporada) }}" class="text-gray-400 hover:text-white">
            Volver a la temporada
        </a>
    </div>

    @if (session('success'))
        <p class="mb-4 text-green-400">{{ session('success') }}</p>
    @endif

    @if ($errors->any())
        <div class="mb-4 text-red-400">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-gray-300">
            <thead class="bg-gray-700 text-white">
                <tr>
                    <th class="p-3">Versión</th>
                    <th class="p-3">Reglas</th>
                    <th class="p-3">Motivo</th>
                    <th class="p-3">Usuario</th>
                    <th class="p-3">Fecha</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reglas as $regla)
                    <tr class="border-t border-gray-700 align-top">
                        <td class="p-3">v{{ $regla->version }}</td>
                        <td class="p-3 min-w-[18rem]">
                            {{-- Resumen legible de cada categoría; el JSON completo queda a un clic --}}
                            @php
                                $r = is_array($regla->reglas) ? $regla->reglas : [];
                                $nombres = ['inscripcion' => 'Inscripción', 'credencial_por_jugador' => 'Credencial por jugador', 'registro_de_jugadores' => 'Registro de jugadores'];
                                $etiqueta = fn ($clave) => $nombres[$clave] ?? ucfirst(str_replace('_', ' ', (string) $clave));
                                $criterios = ['diferencia_goles' => 'Diferencia de goles', 'goles_favor' => 'Goles a favor'];
                            @endphp
                            <dl class="space-y-2">
                                <div>
                                    <dt class="text-xs uppercase text-gray-400">Puntos</dt>
                                    <dd>
                                        @if (isset($r['clasificacion']))
                                            Victoria {{ $r['clasificacion']['puntos_victoria'] ?? '—' }} · Empate {{ $r['clasificacion']['puntos_empate'] ?? '—' }} · Derrota {{ $r['clasificacion']['puntos_derrota'] ?? '—' }}
                                        @else
                                            <span class="text-amber-300">Sin definir</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs uppercase text-gray-400">Desempates (en orden)</dt>
                                    <dd>{{ ! empty($r['desempates']) ? implode(' → ', array_map(fn ($c) => $criterios[$c] ?? $etiqueta($c), (array) $r['desempates'])) : 'Sin definir' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs uppercase text-gray-400">Ascenso y descenso</dt>
                                    <dd>
                                        @if (isset($r['ascenso_descenso']))
                                            Ascienden {{ $r['ascenso_descenso']['equipos_ascienden'] ?? '—' }} · Descienden {{ $r['ascenso_descenso']['equipos_descienden'] ?? '—' }}
                                        @else
                                            <span class="text-amber-300">Sin definir</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs uppercase text-gray-400">Cuotas</dt>
                                    <dd>
                                        @forelse ((array) ($r['cuotas'] ?? []) as $nombre => $monto)
                                            <span class="mr-3">{{ $etiqueta($nombre) }}: ${{ number_format((float) $monto, 2) }}</span>
                                        @empty
                                            <span class="text-amber-300">Sin definir</span>
                                        @endforelse
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs uppercase text-gray-400">Fechas límite</dt>
                                    <dd>
                                        @forelse ((array) ($r['fechas_limite'] ?? []) as $nombre => $fecha)
                                            <span class="mr-3">{{ $etiqueta($nombre) }}: {{ \Illuminate\Support\Carbon::hasFormat((string) $fecha, 'Y-m-d') ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', (string) $fecha)->format('d/m/Y') : $fecha }}</span>
                                        @empty
                                            <span class="text-amber-300">Sin definir</span>
                                        @endforelse
                                    </dd>
                                </div>
                            </dl>
                            <details class="mt-2">
                                <summary class="cursor-pointer text-xs text-blue-300">Ver JSON</summary>
                                <pre class="mt-2 whitespace-pre-wrap text-xs text-gray-400">{{ json_encode($regla->reglas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            </details>
                        </td>
                        <td class="p-3">{{ $regla->motivo }}</td>
                        <td class="p-3">{{ $regla->usuario?->name ?? 'No disponible' }}</td>
                        <td class="p-3 whitespace-nowrap">{{ $regla->created_at?->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="p-4 text-center">No hay reglas registradas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @can('reglas_temporada.editar')
        @if ($temporada->estado !== 'cerrada')
            <div class="border-t border-gray-700 mt-6 pt-6">
                <h3 class="text-lg font-semibold text-white mb-4">Registrar nuevas reglas</h3>

                <form method="POST" action="{{ route('temporadas.reglas.store', $temporada) }}">
                    @csrf

                    {{-- Se parte de la versión vigente; las categorías obligatorias que le falten se completan con un ejemplo --}}
                    @php
                        $vigente = array_merge([
                            'cuotas' => ['inscripcion' => 0],
                            'fechas_limite' => ['inscripcion' => now()->format('Y-m-d')],
                            'clasificacion' => ['puntos_victoria' => 3, 'puntos_empate' => 1, 'puntos_derrota' => 0],
                            'desempates' => ['diferencia_goles', 'goles_favor'],
                            'ascenso_descenso' => ['equipos_ascienden' => 0, 'equipos_descienden' => 0],
                        ], is_array($reglas->first()?->reglas) ? $reglas->first()->reglas : []);
                        $nombresClave = ['inscripcion' => 'Inscripción', 'credencial_por_jugador' => 'Credencial por jugador', 'registro_de_jugadores' => 'Registro de jugadores'];
                        $nombreDe = fn ($clave) => $nombresClave[$clave] ?? ucfirst(str_replace('_', ' ', (string) $clave));
                        // Los renglones guardados y dos vacíos para agregar; un renglón sin nombre no se guarda
                        $filas = fn (array $pares) => array_merge(array_map(fn ($clave, $valor) => ['nombre' => $nombreDe($clave), 'valor' => $valor], array_keys($pares), $pares), [['nombre' => '', 'valor' => ''], ['nombre' => '', 'valor' => '']]);
                        $cuotas = old('reglas.cuotas', $filas((array) $vigente['cuotas']));
                        $fechas = old('reglas.fechas_limite', $filas((array) $vigente['fechas_limite']));
                        $desempates = array_values((array) old('reglas.desempates', (array) $vigente['desempates']));
                        $opcionesDesempate = ['' => '— Ninguno —', 'diferencia_goles' => 'Diferencia de goles', 'goles_favor' => 'Goles a favor'];
                        $campo = 'w-full rounded-lg bg-gray-900 border border-gray-600 text-white p-2';
                    @endphp
                    <p class="mb-4 text-sm text-gray-400">Parte de las reglas vigentes. Al guardar se crea una versión nueva y la anterior se conserva en el historial.</p>

                    <div class="grid gap-6 md:grid-cols-2">
                        <fieldset class="rounded-lg border border-gray-700 p-4">
                            <legend class="px-1 text-sm font-semibold text-white">Puntos por partido</legend>
                            <div class="grid grid-cols-3 gap-3">
                                @foreach (['puntos_victoria' => 'Victoria', 'puntos_empate' => 'Empate', 'puntos_derrota' => 'Derrota'] as $clave => $texto)
                                    <label class="text-sm text-gray-300">{{ $texto }}
                                        <input type="number" min="0" step="1" required name="reglas[clasificacion][{{ $clave }}]" value="{{ old('reglas.clasificacion.'.$clave, $vigente['clasificacion'][$clave] ?? '') }}" class="mt-1 {{ $campo }}">
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <fieldset class="rounded-lg border border-gray-700 p-4">
                            <legend class="px-1 text-sm font-semibold text-white">Ascenso y descenso</legend>
                            <div class="grid grid-cols-2 gap-3">
                                @foreach (['equipos_ascienden' => 'Equipos que suben', 'equipos_descienden' => 'Equipos que bajan'] as $clave => $texto)
                                    <label class="text-sm text-gray-300">{{ $texto }}
                                        <input type="number" min="0" step="1" required name="reglas[ascenso_descenso][{{ $clave }}]" value="{{ old('reglas.ascenso_descenso.'.$clave, $vigente['ascenso_descenso'][$clave] ?? '') }}" class="mt-1 {{ $campo }}">
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <fieldset class="rounded-lg border border-gray-700 p-4">
                            <legend class="px-1 text-sm font-semibold text-white">Desempates, en orden</legend>
                            <div class="grid grid-cols-2 gap-3">
                                @foreach ([0 => 'Primer criterio', 1 => 'Segundo criterio'] as $posicion => $texto)
                                    <label class="text-sm text-gray-300">{{ $texto }}
                                        <select name="reglas[desempates][]" class="mt-1 {{ $campo }}">
                                            @foreach ($opcionesDesempate as $valor => $nombre)
                                                <option value="{{ $valor }}" @selected(($desempates[$posicion] ?? '') === $valor)>{{ $nombre }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                @endforeach
                            </div>
                            <p class="mt-2 text-xs text-gray-400">Si siguen empatados después del último criterio, la liguilla pide resolverlo a mano.</p>
                        </fieldset>

                        <fieldset class="rounded-lg border border-gray-700 p-4">
                            <legend class="px-1 text-sm font-semibold text-white">Cuotas (pesos)</legend>
                            <div class="space-y-2">
                                @foreach ($cuotas as $n => $fila)
                                    <div class="grid grid-cols-[1fr_8rem] gap-2">
                                        <input type="text" name="reglas[cuotas][{{ $n }}][nombre]" value="{{ $fila['nombre'] ?? '' }}" placeholder="Concepto, p. ej. Inscripción" aria-label="Concepto de la cuota {{ $n + 1 }}" class="{{ $campo }}">
                                        <input type="number" min="0" step="0.01" name="reglas[cuotas][{{ $n }}][valor]" value="{{ $fila['valor'] ?? '' }}" placeholder="0.00" aria-label="Monto de la cuota {{ $n + 1 }}" class="{{ $campo }}">
                                    </div>
                                @endforeach
                            </div>
                            <p class="mt-2 text-xs text-gray-400">Para quitar una cuota, borra su concepto.</p>
                        </fieldset>

                        <fieldset class="rounded-lg border border-gray-700 p-4 md:col-span-2">
                            <legend class="px-1 text-sm font-semibold text-white">Fechas límite</legend>
                            <div class="grid gap-2 md:grid-cols-2">
                                @foreach ($fechas as $n => $fila)
                                    <div class="grid grid-cols-[1fr_11rem] gap-2">
                                        <input type="text" name="reglas[fechas_limite][{{ $n }}][nombre]" value="{{ $fila['nombre'] ?? '' }}" placeholder="Trámite, p. ej. Inscripción" aria-label="Trámite de la fecha límite {{ $n + 1 }}" class="{{ $campo }}">
                                        <input type="date" name="reglas[fechas_limite][{{ $n }}][valor]" value="{{ $fila['valor'] ?? '' }}" aria-label="Fecha límite {{ $n + 1 }}" class="{{ $campo }}">
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>

                    <label for="motivo" class="block text-sm text-gray-300 mt-6 mb-2">Motivo del cambio</label>
                    <textarea id="motivo" name="motivo" maxlength="1000" required class="w-full rounded-lg bg-gray-900 border border-gray-600 text-white p-3">{{ old('motivo') }}</textarea>

                    <button type="submit" class="mt-4 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        Guardar nueva versión
                    </button>
                </form>
            </div>
        @else
            <p class="mt-6 text-amber-300">La temporada está cerrada. Solo se permite consultar sus reglas.</p>
        @endif
    @endcan
</div>
@endsection