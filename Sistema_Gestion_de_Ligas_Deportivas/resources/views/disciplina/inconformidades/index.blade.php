@extends('layouts.admin')

@section('title', 'Inconformidades y Recursos - SGLD')
@section('header', 'Inconformidades y Recursos')

@section('content')
<main class="mx-auto max-w-7xl p-6 space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold uppercase tracking-widest text-emerald-400">Régimen Disciplinario</p>
            <h1 class="mt-2 text-3xl font-bold text-white">Inconformidades y Recursos de Apelación</h1>
            <p class="mt-1 text-sm text-gray-400">
                Primera instancia ante el Tribunal de Penas y segunda instancia ante autoridad superior con historial inmutable.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @can('create', App\Models\RecursoInconformidad::class)
                <a href="{{ route('disciplina.inconformidades.create') }}" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-400 transition">
                    + Presentar inconformidad
                </a>
            @endcan
        </div>
    </div>

    @if (session('success'))
        <div role="status" class="rounded-lg border border-emerald-700 bg-emerald-950 p-4 text-emerald-200">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div role="alert" class="rounded-lg border border-red-700 bg-red-950 p-4 text-red-200">{{ session('error') }}</div>
    @endif

    <section class="rounded-xl border border-gray-700 bg-gray-800 p-4">
        <form method="GET" action="{{ route('disciplina.inconformidades.index') }}" class="flex flex-wrap items-center gap-4">
            <div class="flex-1 min-w-[220px]">
                <label for="buscar" class="sr-only">Buscar</label>
                <input
                    type="text"
                    name="buscar"
                    id="buscar"
                    value="{{ $buscar }}"
                    placeholder="Buscar por folio, club apelante o fundamentos..."
                    class="w-full rounded-lg border border-gray-600 bg-gray-900 px-4 py-2 text-sm text-white placeholder-gray-400 focus:border-emerald-500 focus:outline-none"
                >
            </div>

            <div>
                <label for="instancia" class="sr-only">Instancia</label>
                <select name="instancia" id="instancia" class="rounded-lg border border-gray-600 bg-gray-900 px-4 py-2 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    <option value="">Todas las instancias</option>
                    <option value="primera" {{ $instanciaFiltro === 'primera' ? 'selected' : '' }}>1.ª Instancia (Inconformidad)</option>
                    <option value="segunda" {{ $instanciaFiltro === 'segunda' ? 'selected' : '' }}>2.ª Instancia (Apelación)</option>
                </select>
            </div>

            <div>
                <label for="estado" class="sr-only">Estado</label>
                <select name="estado" id="estado" class="rounded-lg border border-gray-600 bg-gray-900 px-4 py-2 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    <option value="">Todos los estados</option>
                    <option value="Pendiente" {{ $estadoFiltro === 'Pendiente' ? 'selected' : '' }}>Pendiente</option>
                    <option value="Admitido" {{ $estadoFiltro === 'Admitido' ? 'selected' : '' }}>Admitido</option>
                    <option value="Rechazado" {{ $estadoFiltro === 'Rechazado' ? 'selected' : '' }}>Rechazado</option>
                </select>
            </div>

            <button type="submit" class="rounded-lg bg-emerald-600 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-500">Filtrar</button>

            @if ($buscar !== '' || $instanciaFiltro !== '' || $estadoFiltro !== '')
                <a href="{{ route('disciplina.inconformidades.index') }}" class="rounded-lg border border-gray-600 px-4 py-2 text-sm font-semibold text-gray-300 hover:bg-gray-700">
                    Limpiar
                </a>
            @endif
        </form>
    </section>

    <section class="rounded-xl border border-gray-700 bg-gray-800 overflow-hidden">
        @if ($recursos->isEmpty())
            <div class="p-10 text-center text-gray-400">
                <p class="text-base">No se encontraron inconformidades o recursos registrados.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-200">
                    <thead class="bg-gray-900/70 text-xs uppercase text-gray-400 border-b border-gray-700">
                        <tr>
                            <th class="px-4 py-3">Folio</th>
                            <th class="px-4 py-3">Instancia</th>
                            <th class="px-4 py-3">Club apelante</th>
                            <th class="px-4 py-3">Objeto / Partido</th>
                            <th class="px-4 py-3">Motivo</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-700/70">
                        @foreach ($recursos as $item)
                            <tr class="hover:bg-gray-900/40">
                                <td class="px-4 py-3 font-mono font-semibold text-emerald-300">
                                    {{ $item->folio ?? '#'.$item->id }}
                                    @if ($item->recursoOrigen)
                                        <span class="block text-[11px] font-sans text-gray-400">Apela: {{ $item->recursoOrigen->folio ?? '#'.$item->recursoOrigen->id }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($item->esSegundaInstancia())
                                        <span class="rounded bg-indigo-500/20 px-2 py-0.5 text-xs font-semibold text-indigo-300">2.ª Instancia</span>
                                    @else
                                        <span class="rounded bg-cyan-500/20 px-2 py-0.5 text-xs font-semibold text-cyan-300">1.ª Instancia</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-medium text-white">
                                    {{ $item->clubApelante?->nombre ?? 'Club' }}
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-300">
                                    @if ($item->partido)
                                        <div>{{ $item->partido->local?->nombre }} vs {{ $item->partido->visitante?->nombre }}</div>
                                    @endif
                                    @if ($item->sancion)
                                        <div class="text-gray-400">Sanción{{ $item->sancion->persona ? ' a '.$item->sancion->persona->nombre.' '.$item->sancion->persona->apellidos : ' #'.$item->sancion->id }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs">{{ $item->etiquetaMotivo() }}</td>
                                <td class="px-4 py-3">
                                    @php
                                        $badge = match ($item->estado) {
                                            'Admitido' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                                            'Rechazado' => 'bg-red-500/20 text-red-300 border-red-500/40',
                                            default => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                                        };
                                    @endphp
                                    <span class="inline-block rounded border px-2.5 py-0.5 text-xs font-semibold {{ $badge }}">
                                        {{ $item->estado }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('disciplina.inconformidades.show', $item) }}" class="rounded bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">
                                        Ver expediente e historial
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-gray-700 px-4 py-3">
                {{ $recursos->links() }}
            </div>
        @endif
    </section>
</main>
@endsection
