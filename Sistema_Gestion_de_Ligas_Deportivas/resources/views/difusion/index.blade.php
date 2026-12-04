@extends('layouts.admin')

@section('title', 'Exportar para difusión - SGLD')
@section('header', 'Exportar para difusión')

{{-- HU-068 (RF-16.1): programación, tabla y boletín en PDF carta e imágenes de 1080 px, con los datos del portal público --}}
@section('content')
<div class="space-y-6">
    <p class="max-w-3xl text-sm text-gray-300">
        Descarga lo que se manda a la prensa y a los portales locales. Es la misma información del portal público:
        solo jornadas publicadas, resultados oficiales y sanciones validadas. El PDF es tamaño carta; las imágenes miden
        1080 × 1350 px, el formato vertical de redes sociales. Si no cabe en una imagen, se reparte en varias.
    </p>

    @if ($errors->any())
        <x-alert type="error" :message="$errors->first()" />
    @endif
    @unless ($gdDisponible)
        <x-alert type="error" message="El servidor no tiene la extensión GD de PHP: las imágenes no se pueden generar. Actívala en php.ini (extension=gd); el PDF sí funciona." />
    @endunless

    @php
        $parametros = ['semana' => $lunes->toDateString(), 'grupo' => $grupo?->id];
        $enlaces = function (string $tipo, int $imagenes) use ($parametros): array {
            $lista = [];
            for ($pagina = 1; $pagina <= $imagenes; $pagina++) {
                $lista[] = [
                    'texto' => $imagenes > 1 ? 'Imagen '.$pagina.' de '.$imagenes : 'Imagen (PNG)',
                    'url' => route('difusion.exportar', [$tipo, 'imagen', ...$parametros, 'pagina' => $pagina]),
                ];
            }

            return $lista;
        };
    @endphp

    <section class="rounded-2xl border border-gray-700 bg-gray-800 p-4 sm:p-6" aria-labelledby="titulo-programacion">
        <h2 id="titulo-programacion" class="text-xl font-bold text-white">Programación de la semana</h2>
        <form method="GET" action="{{ route('difusion.index') }}" class="mt-3 flex flex-wrap items-end gap-3">
            <div>
                <label for="semana" class="mb-1 block text-sm text-gray-300">Cualquier día de la semana</label>
                <input id="semana" name="semana" type="date" value="{{ $lunes->toDateString() }}" class="rounded-lg border border-gray-600 bg-gray-900 p-2.5 text-white">
            </div>
            @if ($grupo)
                <input type="hidden" name="grupo" value="{{ $grupo->id }}">
            @endif
            <x-button type="submit" variante="secundario">Cambiar semana</x-button>
        </form>
        <p class="mt-3 text-sm text-gray-400">{{ $documentos['programacion']['subtitulo'] }} · {{ collect($documentos['programacion']['secciones'])->sum(fn ($s) => count($s['filas'])) }} partidos publicados</p>
        <div class="mt-4 flex flex-wrap gap-3">
            <x-button :href="route('difusion.exportar', ['programacion', 'pdf', ...$parametros])">PDF carta</x-button>
            @if ($gdDisponible)
                @foreach ($enlaces('programacion', $imagenes['programacion']) as $enlace)
                    <x-button :href="$enlace['url']" variante="secundario">{{ $enlace['texto'] }}</x-button>
                @endforeach
            @endif
        </div>
    </section>

    <section class="rounded-2xl border border-gray-700 bg-gray-800 p-4 sm:p-6" aria-labelledby="titulo-tabla">
        <h2 id="titulo-tabla" class="text-xl font-bold text-white">Tabla de posiciones</h2>
        @if ($grupos->isEmpty())
            <p class="mt-3 text-gray-300">Todavía no hay tablas de posiciones en la temporada en curso.</p>
        @else
            <form method="GET" action="{{ route('difusion.index') }}" class="mt-3 flex flex-wrap items-end gap-3">
                <input type="hidden" name="semana" value="{{ $lunes->toDateString() }}">
                <div>
                    <label for="grupo" class="mb-1 block text-sm text-gray-300">Grupo</label>
                    <select id="grupo" name="grupo" class="rounded-lg border border-gray-600 bg-gray-900 p-2.5 text-white">
                        @foreach ($grupos as $opcion)
                            <option value="{{ $opcion->id }}" @selected($grupo?->id === $opcion->id)>{{ $opcion->temporada?->esEspecial() ? $opcion->temporada->etiquetaTipo().' · ' : '' }}{{ $opcion->categoria?->nombre }} · {{ $opcion->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <x-button type="submit" variante="secundario">Cambiar grupo</x-button>
            </form>
            <p class="mt-3 text-sm text-gray-400">{{ $documentos['tabla']['subtitulo'] ?? '' }}</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <x-button :href="route('difusion.exportar', ['tabla', 'pdf', ...$parametros])">PDF carta</x-button>
                @if ($gdDisponible)
                    @foreach ($enlaces('tabla', $imagenes['tabla']) as $enlace)
                        <x-button :href="$enlace['url']" variante="secundario">{{ $enlace['texto'] }}</x-button>
                    @endforeach
                @endif
            </div>
        @endif
    </section>

    <section class="rounded-2xl border border-gray-700 bg-gray-800 p-4 sm:p-6" aria-labelledby="titulo-boletin">
        <h2 id="titulo-boletin" class="text-xl font-bold text-white">Boletín de castigados</h2>
        <p class="mt-3 text-sm text-gray-400">{{ $documentos['boletin']['subtitulo'] }}</p>
        <div class="mt-4 flex flex-wrap gap-3">
            <x-button :href="route('difusion.exportar', ['boletin', 'pdf', ...$parametros])">PDF carta</x-button>
            @if ($gdDisponible)
                @foreach ($enlaces('boletin', $imagenes['boletin']) as $enlace)
                    <x-button :href="$enlace['url']" variante="secundario">{{ $enlace['texto'] }}</x-button>
                @endforeach
            @endif
        </div>
    </section>
</div>
@endsection
