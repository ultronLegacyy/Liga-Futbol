@extends('layouts.admin')

@section('title', 'Presentar Inconformidad - SGLD')
@section('header', 'Presentar Inconformidad')

@section('content')
<main class="mx-auto max-w-4xl p-6 space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-sm font-semibold uppercase tracking-widest text-emerald-400">Primera Instancia · HU-048 / RF-10.5</p>
            <h1 class="mt-2 text-2xl font-bold text-white">Registrar Inconformidad ante la Comisión Disciplinaria</h1>
            <p class="mt-1 text-sm text-gray-400">
                Adjunte los fundamentos escritos, evidencia de respaldo y el comprobante de fianza reglamentario.
            </p>
        </div>

        <a href="{{ route('disciplina.inconformidades.index') }}" class="rounded-lg border border-gray-600 px-4 py-2 text-sm font-semibold text-gray-300 hover:bg-gray-700">
            Volver al listado
        </a>
    </div>

    <div class="rounded-xl border border-indigo-500/30 bg-indigo-950/20 p-4 text-xs text-indigo-200 space-y-1">
        <p><strong>Parámetros de recepción (Anexo B · RF-10.5):</strong></p>
        <p>
            Plazo posterior al partido:
            <strong>{{ $plazoHoras > 0 ? "{$plazoHoras} horas" : 'Abierto (sin límite horario configurado)' }}</strong>
            · Comprobante de fianza: <strong>{{ $requiereFianza ? 'Obligatorio' : 'Opcional' }}</strong>
        </p>
    </div>

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-700 bg-red-950 p-4 text-sm text-red-200">
            {{ $errors->first() }}
        </div>
    @endif

    @php
        $oldEscalar = static fn (string $campo, mixed $porDefecto = ''): string => is_scalar(old($campo))
            ? (string) old($campo)
            : (is_scalar($porDefecto) ? (string) $porDefecto : '');
    @endphp

    <section class="rounded-xl border border-gray-700 bg-gray-800 p-6">
        <form action="{{ route('disciplina.inconformidades.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf

            @if (auth()->user()?->club_id === null)
                <div>
                    <label for="club_apelante_id" class="block text-sm font-semibold text-gray-200 mb-1">Club apelante *</label>
                    <select id="club_apelante_id" name="club_apelante_id" required class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">Seleccione un club...</option>
                        @foreach ($clubes as $club)
                            <option value="{{ $club->id }}" @selected($oldEscalar('club_apelante_id') === (string) $club->id)>
                                {{ $club->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="partido_id" class="block text-sm font-semibold text-gray-200 mb-1">Partido impugnado</label>
                    <select id="partido_id" name="partido_id" class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">-- Seleccione partido (opcional si impugna sanción directa) --</option>
                        @foreach ($partidos as $partido)
                            <option value="{{ $partido->id }}" @selected($oldEscalar('partido_id', $partidoPreseleccionado) === (string) $partido->id)>
                                J{{ $partido->jornada?->numero_jornada ?? '?' }} · {{ $partido->local?->nombre }} vs {{ $partido->visitante?->nombre }} ({{ $partido->fecha_partido?->format('d/m/Y') ?? 'Sin fecha' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="sancion_id" class="block text-sm font-semibold text-gray-200 mb-1">Sanción disciplinaria vinculada (opcional)</label>
                    <select id="sancion_id" name="sancion_id" class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">-- Ninguna / Impugnación directa de partido --</option>
                        @foreach ($sanciones as $sancion)
                            <option value="{{ $sancion->id }}" @selected($oldEscalar('sancion_id', $sancionPreseleccionada) === (string) $sancion->id)>
                                Sanción #{{ $sancion->id }} — {{ $sancion->persona ? "{$sancion->persona->nombre} {$sancion->persona->apellidos}" : ($sancion->equipo?->nombre ?? 'Club') }} ({{ $sancion->estado }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label for="motivo_impugnacion" class="block text-sm font-semibold text-gray-200 mb-1">Motivo de la inconformidad *</label>
                <select id="motivo_impugnacion" name="motivo_impugnacion" required class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    @foreach ($motivos as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected($oldEscalar('motivo_impugnacion', 'reporte_arbitral') === $clave)>
                            {{ $etiqueta }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="fundamentos" class="block text-sm font-semibold text-gray-200 mb-1">Exposición escrita de hechos y fundamentos *</label>
                <textarea
                    id="fundamentos"
                    name="fundamentos"
                    rows="5"
                    required
                    minlength="15"
                    placeholder="Describa de forma clara los hechos impugnados, minutaje o jugador involucrado y los artículos reglamentarios invocados..."
                    class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white placeholder-gray-500 focus:border-emerald-500 focus:outline-none"
                >{{ $oldEscalar('fundamentos') }}</textarea>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="evidencia_pdf" class="block text-sm font-semibold text-gray-200 mb-1">Evidencia documental (PDF, JPG o PNG) *</label>
                    <input
                        type="file"
                        id="evidencia_pdf"
                        name="evidencia_pdf"
                        required
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-gray-200 file:mr-3 file:rounded file:border-0 file:bg-emerald-700 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-white"
                    >
                </div>

                <div>
                    <label for="comprobante_fianza" class="block text-sm font-semibold text-gray-200 mb-1">
                        Comprobante de fianza (PDF, JPG o PNG) {{ $requiereFianza ? '*' : '(opcional)' }}
                    </label>
                    <input
                        type="file"
                        id="comprobante_fianza"
                        name="comprobante_fianza"
                        {{ $requiereFianza ? 'required' : '' }}
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-gray-200 file:mr-3 file:rounded file:border-0 file:bg-indigo-700 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-white"
                    >
                </div>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="monto_fianza" class="block text-sm font-semibold text-gray-200 mb-1">Monto de fianza depositada (opcional)</label>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        max="999999.99"
                        id="monto_fianza"
                        name="monto_fianza"
                        value="{{ $oldEscalar('monto_fianza') }}"
                        placeholder="Ej. 500.00 (si aplica)"
                        class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white placeholder-gray-500 focus:border-emerald-500 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="referencia_fianza" class="block text-sm font-semibold text-gray-200 mb-1">Referencia / folio de pago de fianza</label>
                    <input
                        type="text"
                        id="referencia_fianza"
                        name="referencia_fianza"
                        value="{{ $oldEscalar('referencia_fianza') }}"
                        placeholder="Ej. DEP-FIANZA-2026-01"
                        class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white placeholder-gray-500 focus:border-emerald-500 focus:outline-none"
                    >
                </div>
            </div>

            <div class="flex justify-end gap-3 pt-2">
                <a href="{{ route('disciplina.inconformidades.index') }}" class="rounded-lg border border-gray-600 px-4 py-2 text-sm font-semibold text-gray-300 hover:bg-gray-700">
                    Cancelar
                </a>
                <button type="submit" class="rounded-lg bg-emerald-600 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-400">
                    Registrar inconformidad ante Comisión
                </button>
            </div>
        </form>
    </section>
</main>
@endsection
