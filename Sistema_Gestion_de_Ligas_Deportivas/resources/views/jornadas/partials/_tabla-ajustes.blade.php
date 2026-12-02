@php
    $mostrarJornada = $mostrarJornada ?? false;
@endphp

<x-table caption="Historial de ajustes manuales de programación">
    <thead class="bg-gray-700/50 text-gray-200 uppercase text-xs">
        <tr>
            <th scope="col" class="px-4 py-3 text-left">Fecha Registro</th>
            @if ($mostrarJornada)
                <th scope="col" class="px-4 py-3 text-left">Jornada</th>
            @endif
            <th scope="col" class="px-4 py-3 text-left">Usuario</th>
            <th scope="col" class="px-4 py-3 text-left">Tipo</th>
            <th scope="col" class="px-4 py-3 text-left">Cambio Realizado</th>
            <th scope="col" class="px-4 py-3 text-left">Motivo</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-gray-700">
        @foreach ($ajustes as $ajuste)
            <tr class="hover:bg-gray-750">
                <td class="px-4 py-3 text-sm text-gray-300 whitespace-nowrap">
                    <div>{{ $ajuste->created_at->format('d/m/Y') }}</div>
                    <div class="text-xs text-gray-500">{{ $ajuste->created_at->format('H:i:s') }} hrs</div>
                </td>
                @if ($mostrarJornada)
                    <td class="px-4 py-3 text-xs text-gray-300 whitespace-nowrap">
                        @if ($ajuste->jornada)
                            Jornada {{ $ajuste->jornada->numero_jornada }}
                        @else
                            <span class="text-amber-300 italic">Jornada previa (regenerada)</span>
                        @endif
                    </td>
                @endif
                <td class="px-4 py-3 text-sm text-white font-medium whitespace-nowrap">
                    {{ $ajuste->usuario->name ?? 'Usuario #'.$ajuste->usuario_id }}
                </td>
                <td class="px-4 py-3 text-sm whitespace-nowrap">
                    <x-badge variant="info">{{ $ajuste->etiquetaTipo() }}</x-badge>
                </td>
                <td class="px-4 py-3 text-xs text-gray-300 space-y-1">
                    @if ($ajuste->cambioEnfrentamiento())
                        <div>
                            <span class="text-gray-400 line-through">{{ $ajuste->equipoLocalAnterior->nombre ?? 'Local' }} vs {{ $ajuste->equipoVisitanteAnterior->nombre ?? 'Visitante' }}</span>
                            <span class="mx-1">&rarr;</span>
                            <span class="text-green-400 font-medium">{{ $ajuste->equipoLocalNuevo->nombre ?? 'Local' }} vs {{ $ajuste->equipoVisitanteNuevo->nombre ?? 'Visitante' }}</span>
                        </div>
                    @else
                        <div class="text-gray-400">{{ $ajuste->equipoLocalNuevo->nombre ?? 'Local' }} vs {{ $ajuste->equipoVisitanteNuevo->nombre ?? 'Visitante' }}</div>
                    @endif

                    @if ($ajuste->cambioCancha())
                        <div>
                            Cancha: <span class="text-gray-400 line-through">{{ $ajuste->canchaAnterior->nombre ?? 'Sin cancha' }}</span>
                            &rarr; <span class="text-green-400 font-medium">{{ $ajuste->canchaNueva->nombre ?? 'Sin cancha' }}</span>
                        </div>
                    @endif

                    @if ($ajuste->cambioHorario())
                        <div>
                            Horario: <span class="text-gray-400 line-through">{{ $ajuste->fecha_anterior ? $ajuste->fecha_anterior->format('d/m/Y') : '-' }} {{ $ajuste->hora_anterior ? \Carbon\Carbon::parse($ajuste->hora_anterior)->format('H:i') : '' }}</span>
                            &rarr; <span class="text-green-400 font-medium">{{ $ajuste->fecha_nueva ? $ajuste->fecha_nueva->format('d/m/Y') : '-' }} {{ $ajuste->hora_nueva ? \Carbon\Carbon::parse($ajuste->hora_nueva)->format('H:i') : '' }}</span>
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
