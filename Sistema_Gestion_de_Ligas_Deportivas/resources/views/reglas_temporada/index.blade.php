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

                    <label for="reglas_json" class="block text-sm text-gray-300 mb-2">Reglas en formato JSON</label>
                    {{-- Se parte de la versión vigente; las categorías obligatorias que le falten se completan con el ejemplo, para que se pueda guardar --}}
                    @php
                        $reglasIniciales = array_merge([
                            'cuotas' => ['inscripcion' => 0],
                            'fechas_limite' => ['inscripcion' => now()->format('Y-m-d')],
                            'clasificacion' => ['puntos_victoria' => 3, 'puntos_empate' => 1, 'puntos_derrota' => 0],
                            'desempates' => ['diferencia_goles', 'goles_favor'],
                            'ascenso_descenso' => ['equipos_ascienden' => 0, 'equipos_descienden' => 0],
                        ], is_array($reglas->first()?->reglas) ? $reglas->first()->reglas : []);
                    @endphp
                    <p class="mb-2 text-xs text-gray-400">
                        Lleva cinco partes: <b>cuotas</b> (montos en pesos), <b>fechas_limite</b> (AAAA-MM-DD), <b>clasificacion</b> (puntos por victoria, empate y derrota),
                        <b>desempates</b> (en orden: diferencia_goles, goles_favor) y <b>ascenso_descenso</b> (equipos que suben y bajan). Cada cambio crea una versión nueva y la anterior se conserva.
                    </p>
                    <textarea id="reglas_json" name="reglas_json" rows="16" required class="w-full rounded-lg bg-gray-900 border border-gray-600 text-white p-3 font-mono text-sm">{{ old('reglas_json', json_encode($reglasIniciales, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>

                    <label for="motivo" class="block text-sm text-gray-300 mt-4 mb-2">Motivo del cambio</label>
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