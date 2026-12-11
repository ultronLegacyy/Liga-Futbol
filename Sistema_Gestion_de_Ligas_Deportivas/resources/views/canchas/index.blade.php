
@extends('layouts.admin')

@section('title', 'Canchas y sedes - SGLD')
@section('header', 'Canchas y Sedes')

@section('content')
<div class="bg-gray-800 border border-gray-700 rounded-xl p-4 sm:p-6">
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 mb-6">
        <div>
            <h2 class="text-xl font-bold text-white">Catálogo de canchas</h2>
            <p class="text-sm text-gray-400">Canchas y sedes con su capacidad de partidos consecutivos.</p>
        </div>

        @can('create', App\Models\Cancha::class)
            <a href="{{ route('canchas.create') }}" class="self-start px-4 py-2 bg-green-600 text-white font-medium text-sm rounded-lg hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-400 transition">
                + Nueva cancha
            </a>
        @endcan
    </div>

    @if (session('success'))
        <x-alert type="success" :message="session('success')" />
    @endif

    {{-- Catálogo en tarjetas con la vista de cada cancha (rediseño del panel) --}}
    <h3 class="sr-only">Catálogo de canchas y sedes</h3>
    @if ($canchas->isEmpty())
        <p class="py-6 text-center text-gray-400">No hay canchas registradas.</p>
    @else
        <ul class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($canchas as $cancha)
                <li class="overflow-hidden rounded-2xl border border-gray-700 bg-gray-900 shadow-lg">
                    <div class="relative">
                        @if ($cancha->fotoUrl())
                            <img src="{{ $cancha->fotoUrl() }}" alt="Foto de {{ $cancha->nombre }}" class="block h-40 w-full object-cover" loading="lazy">
                        @else
                            <x-panel.cancha-ilustracion :nombre="$cancha->nombre" class="block h-40 w-full" />
                        @endif
                        <span class="absolute left-3 top-3 rounded-full px-3 py-1 text-xs font-bold {{ $cancha->estado === 'Disponible' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $cancha->estado }}</span>
                    </div>
                    <div class="space-y-3 p-4">
                        <div>
                            <h4 class="display text-2xl text-white">{{ $cancha->nombre }}</h4>
                            <p class="text-sm text-gray-400">{{ $cancha->direccion_ubicacion ?? 'Sin dirección registrada' }}</p>
                        </div>
                        <p class="inline-flex rounded-full bg-gray-800 px-3 py-1 text-xs font-semibold text-gray-200">{{ $cancha->capacidad_partidos_consecutivos }} partidos consecutivos</p>
                        <div class="flex flex-wrap gap-2 pt-1">
                            <a href="{{ route('canchas.show', $cancha) }}" class="inline-flex min-h-11 items-center rounded-xl bg-electrico px-4 text-sm font-bold text-white hover:bg-electrico-claro focus:outline-none focus:ring-2 focus:ring-blue-400">
                                Ver<span class="sr-only"> {{ $cancha->nombre }}</span>
                            </a>
                            @can('view', $cancha)
                                <a href="{{ route('canchas.bloqueos.index', $cancha) }}" class="inline-flex min-h-11 items-center rounded-xl border border-gray-600 px-4 text-sm font-semibold text-gray-100 hover:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-400">
                                    Disponibilidad y Bloqueos<span class="sr-only"> de {{ $cancha->nombre }}</span>
                                </a>
                            @endcan
                            @can('update', $cancha)
                                <a href="{{ route('canchas.edit', $cancha) }}" class="inline-flex min-h-11 items-center rounded-xl border border-gray-600 px-4 text-sm font-semibold text-yellow-300 hover:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-yellow-400">
                                    Editar<span class="sr-only"> {{ $cancha->nombre }}</span>
                                </a>
                            @endcan
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
