@extends('layouts.admin')

@section('title', 'Cierre de la temporada '.$temporada->nombre.' - SGLD')
@section('header', 'Cierre de temporada')

@section('content')
{{-- HU-059 (RF-11.5): con todas las fases terminadas se emite el informe final y la temporada pasa a cerrada --}}
<div class="bg-gray-800 border border-gray-700 rounded-xl p-4 sm:p-6 max-w-5xl space-y-6">
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-4">
        <div>
            <h2 class="text-xl font-bold text-white">Temporada {{ $temporada->nombre }}</h2>
            <p class="text-sm text-gray-400">El informe final reúne las tablas finales, los campeones y los ascensos y descensos. Al emitirlo, la temporada queda cerrada y solo se consulta.</p>
        </div>
        <a href="{{ route('temporadas.show', $temporada) }}" class="self-start text-gray-400 hover:text-white focus:outline-none focus:ring-2 focus:ring-gray-400 rounded">
            Volver a la temporada
        </a>
    </div>

    @if (session('success'))
        <x-alert type="success" :message="session('success')" />
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-500/30 bg-red-500/10 p-4 text-sm text-red-300">
            <p class="font-semibold">No se cerró la temporada:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($informe !== null)
        <section aria-labelledby="titulo-informe" class="space-y-3">
            <h3 id="titulo-informe" class="text-lg font-semibold text-white">Informe final emitido <x-badge variant="gray">Temporada cerrada</x-badge></h3>
            <p class="text-sm text-gray-300">Emitido el {{ $informe->emitido_en->timezone('America/Mexico_City')->format('d/m/Y H:i') }} h por {{ $informe->emitidoPor?->name ?? 'Sin dato' }}.</p>
            <a href="{{ route('temporadas.informe-final', $temporada) }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                Descargar informe final (PDF)
            </a>
        </section>
    @elseif ($revision === null)
        <p class="text-sm text-gray-300">Esta temporada todavía no tiene informe final. Lo emite quien tiene permiso de cerrar la temporada.</p>
    @else
        <section aria-labelledby="titulo-revision" class="space-y-4">
            <h3 id="titulo-revision" class="text-lg font-semibold text-white">Revisión antes de cerrar</h3>

            @if ($revision['problemas'] !== [])
                <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-200">
                    <p class="font-semibold">Todavía no se puede cerrar:</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($revision['problemas'] as $problema)
                            <li>{{ $problema }}</li>
                        @endforeach
                    </ul>
                </div>
            @else
                <p class="text-sm text-gray-300">Todas las fases terminaron. Vista previa del informe; nada se guarda hasta confirmar.</p>
            @endif

            @if ($revision['avisos'] !== [])
                <div class="rounded-lg border border-sky-500/30 bg-sky-500/10 p-4 text-sm text-sky-200">
                    <p class="font-semibold">Revisa antes de cerrar:</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($revision['avisos'] as $aviso)
                            <li>{{ $aviso }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @foreach ($revision['informe']['grupos'] as $grupo)
                <div class="rounded-lg border border-gray-700 p-4 text-sm text-gray-300">
                    <p class="font-semibold text-white">{{ $grupo['nombre'] }}</p>
                    <p>Campeón: {{ $grupo['campeon'] ?? 'Sin liguilla' }} · Subcampeón: {{ $grupo['subcampeon'] ?? 'Sin liguilla' }}</p>
                    @foreach ($grupo['otras_fases'] ?? [] as $fase)
                        <p>{{ $fase['nombre'] }}: campeón {{ $fase['campeon'] }} · subcampeón {{ $fase['subcampeon'] }}</p>
                    @endforeach
                    @if ($grupo['propuesta'] !== null)
                        <p>Ascienden: {{ implode(', ', $grupo['propuesta']['asciende']) ?: 'Ninguno' }} · Descienden: {{ implode(', ', $grupo['propuesta']['desciende']) ?: 'Ninguno' }} (propuesta versión {{ $grupo['propuesta']['version'] }})</p>
                    @endif
                    <p>Líder de la tabla: {{ $grupo['tabla'][0]['equipo'] ?? 'Sin tabla' }}</p>
                </div>
            @endforeach

            @if ($puedeCerrar && $revision['problemas'] === [])
                <form method="POST" action="{{ route('temporadas.cierre.store', $temporada) }}"
                    onsubmit="return confirm('¿Emitir el informe final y cerrar la temporada? Después ya no se podrá modificar.');">
                    @csrf
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-400">
                        Emitir informe final y cerrar la temporada
                    </button>
                </form>
            @endif
        </section>
    @endif
</div>
@endsection
