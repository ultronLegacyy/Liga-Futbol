@extends('layouts.admin')

@section('title', 'Gestión de Temporadas - SGLD')
@section('header', 'Temporadas Deportivas')

@section('content')
@php
    $filtrosTipo = [
        '' => 'Todos',
        'liga' => 'Torneo de Liga',
        'copa' => 'Torneo de Copa',
        'especial' => 'Torneos Especiales',
    ];
    $hoy = now()->startOfDay();
    $fecha = function ($valor) {
        try {
            return $valor ? \Illuminate\Support\Carbon::parse((string) $valor)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    };
    $coleccion = collect($temporadas ?? []);
    $conteoTipo = fn (string $tipo) => $coleccion->filter(fn ($t) => ($t->tipo ?? 'liga') === $tipo)->count();
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    {{-- Encabezado de la sección: título, resumen en una línea y la acción principal --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="panel-eyebrow">Calendario de la liga</p>
            <h2 class="panel-titulo mt-1">Listado de temporadas y torneos</h2>
            <p class="panel-subtitulo mt-1 max-w-2xl">
                Consulta y administra el Torneo de Liga, el Torneo de Copa y otros torneos especiales con su propio calendario y tabla.
            </p>
        </div>

        @can('create', App\Models\Temporada::class)
            <a href="{{ route('temporadas.create', array_filter(['tipo' => in_array($tipoFiltro ?? '', ['liga', 'copa', 'especial'], true) ? $tipoFiltro : null])) }}"
               class="boton-primario shrink-0">
                <svg aria-hidden="true" viewBox="0 0 20 20" class="h-4 w-4" fill="currentColor"><path d="M10 4a1 1 0 0 1 1 1v4h4a1 1 0 1 1 0 2h-4v4a1 1 0 1 1-2 0v-4H5a1 1 0 1 1 0-2h4V5a1 1 0 0 1 1-1Z"/></svg>
                Nueva temporada
            </a>
        @endcan
    </div>

    {{-- Resumen en una tarjeta tenue con divisiones --}}
    <dl class="resumen-tinte">
        <div><dt>Registrados</dt><dd>{{ $coleccion->count() }}</dd><span>torneos</span></div>
        <div><dt>Liga</dt><dd>{{ $conteoTipo('liga') }}</dd><span>temporadas</span></div>
        <div><dt>Copa</dt><dd>{{ $conteoTipo('copa') }}</dd><span>torneos</span></div>
        <div><dt>Especiales</dt><dd>{{ $conteoTipo('especial') }}</dd><span>torneos</span></div>
    </dl>

    <nav aria-label="Filtrar por tipo de torneo" class="filtro-segmentos">
        @foreach ($filtrosTipo as $valor => $etiqueta)
            @php $activo = ($tipoFiltro ?? '') === $valor; @endphp
            <a href="{{ $valor === '' ? route('temporadas.index') : route('temporadas.index', ['tipo' => $valor]) }}"
               @if ($activo) aria-current="page" @endif
               class="{{ $activo ? 'activo' : '' }}">
                {{ $etiqueta }}
            </a>
        @endforeach
    </nav>

    <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
        @forelse($coleccion as $temporada)
            @php
                $tipo = $temporada->tipo ?? 'liga';
                $inicio = $fecha($temporada->fecha_inicio);
                $fin = $fecha($temporada->fecha_fin);
                $avance = 0;
                $situacion = 'Sin fechas';
                if ($inicio && $fin && $fin->greaterThan($inicio)) {
                    $total = max(1, $inicio->diffInDays($fin));
                    $avance = (int) round(min(100, max(0, $inicio->diffInDays($hoy, false) / $total * 100)));
                    $situacion = $hoy->lessThan($inicio)
                        ? 'Empieza en '.(int) $hoy->diffInDays($inicio).' días'
                        : ($hoy->greaterThan($fin) ? 'Terminó' : 'Faltan '.(int) $hoy->diffInDays($fin).' días');
                }
            @endphp
            <article class="tarjeta-torneo tipo-{{ $tipo }}">
                <header class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <span class="etiqueta-tipo">{{ $temporada->etiquetaTipo() }}</span>
                        <h3 class="mt-1.5 truncate text-base font-semibold text-white" title="{{ $temporada->nombre }}">{{ $temporada->nombre }}</h3>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-xs font-medium">{{ $temporada->estado ?? 'Activa' }}</span>
                </header>

                <p class="mt-3 text-sm text-gray-400">
                    <span class="sr-only">Fecha de inicio:</span>{{ $inicio?->format('d/m/Y') ?? $temporada->fecha_inicio }}
                    <span aria-hidden="true">→</span>
                    <span class="sr-only">Fecha de fin:</span>{{ $fin?->format('d/m/Y') ?? $temporada->fecha_fin }}
                </p>

                <div class="mt-4">
                    <p class="text-xs text-gray-400">{{ $situacion }}</p>
                    <div class="barra-avance mt-1.5" role="img" aria-label="Avance del calendario: {{ $avance }} por ciento">
                        <span style="width: {{ $avance }}%"></span>
                    </div>
                </div>

                <footer class="mt-5 flex flex-wrap gap-2">
                    <a href="{{ route('temporadas.show', $temporada) }}" class="boton-secundario"
                       aria-label="Ver temporada {{ $temporada->nombre }}">Ver</a>
                    @can('update', $temporada)
                        <a href="{{ route('temporadas.edit', $temporada) }}" class="boton-fantasma"
                           aria-label="Editar temporada {{ $temporada->nombre }}">Editar</a>
                    @endcan
                </footer>
            </article>
        @empty
            <div class="vacio-ilustrado md:col-span-2 2xl:col-span-3">
                <svg aria-hidden="true" viewBox="0 0 64 64" class="h-14 w-14"><rect x="8" y="12" width="48" height="44" rx="8" fill="none" stroke="currentColor" stroke-width="3"/><path d="M8 24h48M20 6v12M44 6v12" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                <p>{{ ($tipoFiltro ?? '') !== '' ? 'No hay torneos registrados para el filtro seleccionado.' : 'No hay temporadas registradas actualmente.' }}</p>
            </div>
        @endforelse
    </div>
</div>
@endsection
