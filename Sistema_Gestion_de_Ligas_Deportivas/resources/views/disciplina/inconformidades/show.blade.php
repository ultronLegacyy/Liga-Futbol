@extends('layouts.admin')

@section('title', 'Detalle de Inconformidad y Recurso - SGLD')
@section('header', 'Expediente de Impugnación')

@section('content')
<main class="mx-auto max-w-6xl p-6 space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold uppercase tracking-widest text-emerald-400">
                Trazabilidad e Inmutabilidad Disciplinaria
            </p>
            <h1 class="mt-2 text-3xl font-bold text-white">
                Inconformidad {{ $inconformidadOriginal->folio ?? '#'.$inconformidadOriginal->id }}
                @if ($recursoSegundaInstancia)
                    <span class="text-indigo-300">→ Apelación {{ $recursoSegundaInstancia->folio ?? '#'.$recursoSegundaInstancia->id }}</span>
                @endif
            </h1>
            <p class="mt-1 text-sm text-gray-400">
                Club apelante: <strong class="text-white">{{ $inconformidadOriginal->clubApelante?->nombre ?? 'Club' }}</strong>
                · Motivo: <strong class="text-white">{{ $inconformidadOriginal->etiquetaMotivo() }}</strong>
            </p>
        </div>

        <a href="{{ route('disciplina.inconformidades.index') }}" class="rounded-lg border border-gray-600 px-4 py-2 text-sm font-semibold text-gray-300 hover:bg-gray-700">
            Volver al listado
        </a>
    </div>

    @if (session('success'))
        <div role="status" class="rounded-lg border border-emerald-700 bg-emerald-950 p-4 text-emerald-200">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-700 bg-red-950 p-4 text-sm text-red-200">{{ $errors->first() }}</div>
    @endif

    <!-- Primera Instancia (HU-048) -->
    <section class="rounded-xl border border-gray-700 bg-gray-800 p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-700 pb-3">
            <div>
                <span class="rounded bg-cyan-500/20 px-2.5 py-1 text-xs font-semibold text-cyan-300">Primera Instancia · Tribunal de Penas</span>
                <h2 class="mt-2 text-lg font-bold text-white">{{ $inconformidadOriginal->folio ?? '#'.$inconformidadOriginal->id }}</h2>
            </div>

            @php
                $badgePrimera = match ($inconformidadOriginal->estado) {
                    'Admitido' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                    'Rechazado' => 'bg-red-500/20 text-red-300 border-red-500/40',
                    default => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                };
            @endphp
            <span class="rounded border px-3 py-1 text-xs font-semibold {{ $badgePrimera }}">
                {{ $inconformidadOriginal->etiquetaEstado() }}
            </span>
        </div>

        <div class="grid gap-4 md:grid-cols-2 text-sm text-gray-300">
            <div class="space-y-2 rounded-lg border border-gray-700 bg-gray-900/50 p-4">
                <p><strong class="text-gray-200">Presentado por:</strong> {{ $inconformidadOriginal->presentadoPor?->name ?? 'Delegado del Club' }}</p>
                <p><strong class="text-gray-200">Fecha de registro:</strong> {{ ($inconformidadOriginal->presentado_en ?? $inconformidadOriginal->created_at)?->timezone(\App\Models\RecursoInconformidad::ZONA_HORARIA)->format('d/m/Y H:i') }}</p>
                @if ($inconformidadOriginal->partido)
                    <p>
                        <strong class="text-gray-200">Partido impugnado:</strong>
                        {{ $inconformidadOriginal->partido->local?->nombre }} vs {{ $inconformidadOriginal->partido->visitante?->nombre }}
                        ({{ $inconformidadOriginal->partido->fecha_partido?->format('d/m/Y') ?? 'Sin fecha' }})
                    </p>
                @endif
                @if ($inconformidadOriginal->sancion)
                    @php
                        $sancionVinculada = $inconformidadOriginal->sancion;
                    @endphp
                    <p><strong class="text-gray-200">Sanción vinculada:</strong> {{ $sancionVinculada->tipoMostrado() }}{{ $sancionVinculada->persona ? ' a '.$sancionVinculada->persona->nombre.' '.$sancionVinculada->persona->apellidos : '' }} ({{ $sancionVinculada->estado }})</p>
                    {{-- Admitir no revoca la sanción salvo que se marque la revocación; se dice para que no parezca un error --}}
                    @if ($inconformidadOriginal->estado === App\Models\RecursoInconformidad::ESTADO_ADMITIDO && $sancionVinculada->estaVigente())
                        <p class="text-xs text-amber-300">Se admitió la inconformidad sin revocar la sanción: la sanción sigue vigente.</p>
                    @endif
                @endif
                @if ($inconformidadOriginal->expediente)
                    <p>
                        <strong class="text-gray-200">Expediente disciplinario:</strong>
                        @can('view', $inconformidadOriginal->expediente)
                            <a href="{{ route('disciplina.expedientes.show', $inconformidadOriginal->expediente) }}" class="font-mono text-emerald-300 hover:underline">
                                {{ $inconformidadOriginal->expediente->folio ?? '#'.$inconformidadOriginal->expediente->id }}
                            </a>
                        @else
                            <span class="font-mono">{{ $inconformidadOriginal->expediente->folio ?? '#'.$inconformidadOriginal->expediente->id }}</span>
                        @endcan
                    </p>
                @endif
            </div>

            <div class="space-y-2 rounded-lg border border-gray-700 bg-gray-900/50 p-4">
                <p>
                    <strong class="text-gray-200">Fianza registrada:</strong>
                    @if ($inconformidadOriginal->monto_fianza !== null)
                        ${{ number_format((float) $inconformidadOriginal->monto_fianza, 2) }}
                    @elseif ($inconformidadOriginal->comprobante_fianza)
                        Comprobante adjunto
                    @else
                        No registrada
                    @endif
                    @if ($inconformidadOriginal->referencia_fianza)
                        <span class="text-xs text-gray-400">(Ref. {{ $inconformidadOriginal->referencia_fianza }})</span>
                    @endif
                </p>
                <div class="flex flex-wrap gap-2 pt-1">
                    @if ($inconformidadOriginal->evidencia_pdf)
                        <a href="{{ route('disciplina.inconformidades.evidencia', $inconformidadOriginal) }}" class="rounded bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-600">
                            Descargar evidencia (1.ª instancia)
                        </a>
                    @endif
                    @if ($inconformidadOriginal->comprobante_fianza)
                        <a href="{{ route('disciplina.inconformidades.fianza', $inconformidadOriginal) }}" class="rounded bg-indigo-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-600">
                            Descargar comprobante de fianza
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <div class="rounded-lg border border-gray-700 bg-gray-900/50 p-4 text-sm">
            <h3 class="text-xs font-semibold uppercase text-gray-400 mb-1">Fundamentos escritos del club</h3>
            <p class="text-gray-200 whitespace-pre-line">{{ $inconformidadOriginal->fundamentos ?? 'Sin descripción escrita registrada.' }}</p>
        </div>

        @if ($inconformidadOriginal->estaResuelto())
            <div class="rounded-lg border border-emerald-700/50 bg-emerald-950/20 p-4 text-sm space-y-1">
                <h3 class="text-xs font-semibold uppercase text-emerald-300">Resolución de Primera Instancia (Inmutable)</h3>
                <p class="text-gray-200 whitespace-pre-line">{{ $inconformidadOriginal->resolucion }}</p>
                <p class="text-xs text-gray-400 pt-1">
                    Dictaminado por: {{ $inconformidadOriginal->resueltoPor?->name ?? 'Tribunal de Penas' }}
                    ({{ $inconformidadOriginal->resuelto_por_cargo ?? 'Tribunal de Penas' }})
                    el {{ $inconformidadOriginal->resuelto_en?->timezone(\App\Models\RecursoInconformidad::ZONA_HORARIA)->format('d/m/Y H:i') }}
                </p>
            </div>
        @else
            @can('resolverPrimeraInstancia', $inconformidadOriginal)
                <form action="{{ route('disciplina.inconformidades.resolver-primera', $inconformidadOriginal) }}" method="POST" class="rounded-lg border border-cyan-500/40 bg-cyan-950/20 p-4 space-y-4">
                    @csrf
                    <h3 class="text-sm font-bold text-cyan-200">Emitir Resolución de Primera Instancia (Tribunal de Penas)</h3>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="estado_primera" class="block text-xs font-semibold text-gray-200 mb-1">Sentido del fallo *</label>
                            <select id="estado_primera" name="estado" required class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                                <option value="Admitido">Admitido (a favor del club)</option>
                                <option value="Rechazado">Rechazado (en contra del club)</option>
                            </select>
                        </div>

                        @if ($inconformidadOriginal->sancion && $inconformidadOriginal->sancion->estaVigente())
                            <label class="flex items-center gap-2 text-xs text-gray-200 pt-6 cursor-pointer">
                                <input type="checkbox" name="anular_sancion_vinculada" value="1" class="rounded border-gray-600 bg-gray-900 text-emerald-500">
                                <span>Cancelar sanción vinculada si el fallo es Admitido</span>
                            </label>
                        @endif
                    </div>

                    <div>
                        <label for="resolucion_primera" class="block text-xs font-semibold text-gray-200 mb-1">Resolución motivada *</label>
                        <textarea id="resolucion_primera" name="resolucion" rows="4" required minlength="15" placeholder="Fundamentación y puntos resolutivos del Tribunal de Penas..." class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">{{ is_scalar(old('resolucion')) ? (string) old('resolucion') : '' }}</textarea>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="rounded-lg bg-cyan-600 px-4 py-2 text-sm font-semibold text-white hover:bg-cyan-500">
                            Emitir resolución inmutable (1.ª instancia)
                        </button>
                    </div>
                </form>
            @endcan
        @endif
    </section>

    <!-- Segunda Instancia (HU-049) -->
    @if ($recursoSegundaInstancia)
        <section class="rounded-xl border border-indigo-500/40 bg-gray-800 p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-700 pb-3">
                <div>
                    <span class="rounded bg-indigo-500/20 px-2.5 py-1 text-xs font-semibold text-indigo-300">Segunda Instancia · Recurso de Apelación</span>
                    <h2 class="mt-2 text-lg font-bold text-white">{{ $recursoSegundaInstancia->folio ?? '#'.$recursoSegundaInstancia->id }}</h2>
                </div>

                @php
                    $badgeSegunda = match ($recursoSegundaInstancia->estado) {
                        'Admitido' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                        'Rechazado' => 'bg-red-500/20 text-red-300 border-red-500/40',
                        default => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                    };
                @endphp
                <span class="rounded border px-3 py-1 text-xs font-semibold {{ $badgeSegunda }}">
                    {{ $recursoSegundaInstancia->etiquetaEstado() }}
                </span>
            </div>

            <div class="rounded-lg border border-gray-700 bg-gray-900/50 p-4 text-sm space-y-2">
                <p class="text-xs text-gray-400">
                    Presentado por {{ $recursoSegundaInstancia->presentadoPor?->name ?? 'Delegado del Club' }}
                    el {{ ($recursoSegundaInstancia->presentado_en ?? $recursoSegundaInstancia->created_at)?->timezone(\App\Models\RecursoInconformidad::ZONA_HORARIA)->format('d/m/Y H:i') }}
                </p>
                <p class="text-gray-200 whitespace-pre-line">{{ $recursoSegundaInstancia->fundamentos }}</p>

                @if ($recursoSegundaInstancia->evidencia_pdf)
                    <div class="pt-2">
                        <a href="{{ route('disciplina.inconformidades.evidencia', $recursoSegundaInstancia) }}" class="rounded bg-indigo-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-600">
                            Descargar evidencia adicional (2.ª instancia)
                        </a>
                    </div>
                @endif
            </div>

            @if ($recursoSegundaInstancia->estaResuelto())
                <div class="rounded-lg border border-indigo-600/50 bg-indigo-950/20 p-4 text-sm space-y-1">
                    <h3 class="text-xs font-semibold uppercase text-indigo-300">Resolución Definitiva de Segunda Instancia (Inmutable)</h3>
                    <p class="text-gray-200 whitespace-pre-line">{{ $recursoSegundaInstancia->resolucion }}</p>
                    <p class="text-xs text-gray-400 pt-1">
                        Resuelto por: {{ $recursoSegundaInstancia->resueltoPor?->name ?? 'Presidente' }}
                        ({{ $recursoSegundaInstancia->resuelto_por_cargo ?? 'Presidente' }})
                        el {{ $recursoSegundaInstancia->resuelto_en?->timezone(\App\Models\RecursoInconformidad::ZONA_HORARIA)->format('d/m/Y H:i') }}
                    </p>
                </div>
            @else
                @can('resolverSegundaInstancia', $recursoSegundaInstancia)
                    <form action="{{ route('disciplina.inconformidades.resolver-segunda', $recursoSegundaInstancia) }}" method="POST" class="rounded-lg border border-indigo-500/40 bg-indigo-950/20 p-4 space-y-4">
                        @csrf
                        <h3 class="text-sm font-bold text-indigo-200">Resolver Recurso en Segunda Instancia (Fallo Definitivo)</h3>

                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label for="estado_segunda" class="block text-xs font-semibold text-gray-200 mb-1">Resolución de segunda instancia *</label>
                                <select id="estado_segunda" name="estado" required class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none">
                                    <option value="Admitido">Admitido (revoca fallo de 1.ª instancia)</option>
                                    <option value="Rechazado">Rechazado (confirma fallo de 1.ª instancia)</option>
                                </select>
                            </div>

                            @if ($recursoSegundaInstancia->sancion && $recursoSegundaInstancia->sancion->estaVigente())
                                <label class="flex items-center gap-2 text-xs text-gray-200 pt-6 cursor-pointer">
                                    <input type="checkbox" name="revocar_sancion_vinculada" value="1" class="rounded border-gray-600 bg-gray-900 text-emerald-500">
                                    <span>Revocar sanción vigente vinculada si se admite el recurso</span>
                                </label>
                            @endif
                        </div>

                        <div>
                            <label for="resolucion_segunda" class="block text-xs font-semibold text-gray-200 mb-1">Dictamen definitivo de segunda instancia *</label>
                            <textarea id="resolucion_segunda" name="resolucion" rows="4" required minlength="15" placeholder="Fundamentación definitiva en segunda instancia..." class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none">{{ is_scalar(old('resolucion')) ? (string) old('resolucion') : '' }}</textarea>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                                Emitir resolución definitiva (2.ª instancia)
                            </button>
                        </div>
                    </form>
                @endcan
            @endif
        </section>
    @elseif ($inconformidadOriginal->puedeApelarseEnSegundaInstancia())
        @can('apelarSegundaInstancia', $inconformidadOriginal)
            @php($limiteApelacion = $inconformidadOriginal->fechaLimiteApelacion())
            @if ($inconformidadOriginal->plazoApelacionVencido() && $limiteApelacion !== null)
                <section class="rounded-xl border border-red-500/40 bg-red-950/20 p-6 space-y-2">
                    <h2 class="text-lg font-bold text-red-200">Plazo de Segunda Instancia Vencido</h2>
                    <p class="text-xs text-gray-300">
                        El plazo reglamentario de {{ $plazoApelacionHoras }} horas para interponer recurso de segunda instancia venció el
                        <strong class="text-white">{{ $limiteApelacion->format('d/m/Y H:i') }}</strong>.
                    </p>
                </section>
            @else
                <section class="rounded-xl border border-amber-500/40 bg-amber-950/20 p-6 space-y-4">
                    <div>
                        <h2 class="text-lg font-bold text-amber-200">Interponer Recurso de Segunda Instancia</h2>
                        <p class="text-xs text-gray-300 mt-1">
                            El Tribunal de Penas falló en contra del club. Puede apelar ante segunda instancia
                            @if ($limiteApelacion !== null)
                                hasta el <strong class="text-white">{{ $limiteApelacion->format('d/m/Y H:i') }}</strong> ({{ $plazoApelacionHoras }} horas).
                            @else
                                conforme al reglamento vigente.
                            @endif
                        </p>
                    </div>

                    <form action="{{ route('disciplina.inconformidades.apelar', $inconformidadOriginal) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        <div>
                            <label for="fundamentos_apelacion" class="block text-xs font-semibold text-gray-200 mb-1">Agravios y argumentos de apelación *</label>
                            <textarea id="fundamentos_apelacion" name="fundamentos" rows="4" required minlength="15" placeholder="Exponga por qué solicita revocar el fallo de primera instancia..." class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-white focus:border-amber-500 focus:outline-none">{{ is_scalar(old('fundamentos')) ? (string) old('fundamentos') : '' }}</textarea>
                        </div>

                        <div>
                            <label for="evidencia_apelacion" class="block text-xs font-semibold text-gray-200 mb-1">Evidencia adicional (PDF, JPG o PNG, opcional)</label>
                            <input type="file" id="evidencia_apelacion" name="evidencia_pdf" accept=".pdf,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-sm text-gray-200">
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-500">
                                Presentar recurso de segunda instancia
                            </button>
                        </div>
                    </form>
                </section>
            @endif
        @endcan
    @endif

    <!-- Historial Inmutable Conjunto (HU-048 CA2 / HU-049 CA2) -->
    <section class="rounded-xl border border-gray-700 bg-gray-800 p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-lg font-bold text-white">Historial Inmutable de Actuaciones y Resoluciones</h2>
                <p class="text-xs text-gray-400">Registro cronológico conjunto de primera instancia y recurso de segunda instancia.</p>
            </div>
            <span class="rounded border border-emerald-700/60 bg-emerald-950/40 px-2.5 py-1 text-xs font-semibold text-emerald-300">
                Solo lectura · Inmutable
            </span>
        </div>

        @if ($historial->isEmpty())
            <p class="text-sm text-gray-400">No existen eventos registrados en el historial.</p>
        @else
            <div class="space-y-3">
                @foreach ($historial as $entrada)
                    <div class="rounded-lg border border-gray-700 bg-gray-900/60 p-4 text-xs space-y-1">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-white">
                                {{ $entrada->instancia === 'segunda' ? '2.ª Instancia' : '1.ª Instancia' }} · {{ ['presentacion_primera_instancia' => 'Presentación de la inconformidad', 'resolucion_primera_instancia' => 'Resolución de primera instancia', 'presentacion_segunda_instancia' => 'Presentación de la apelación', 'resolucion_segunda_instancia' => 'Resolución de segunda instancia'][$entrada->tipo_evento] ?? str_replace('_', ' ', ucfirst($entrada->tipo_evento)) }}
                            </span>
                            <span class="text-gray-400">
                                {{ $entrada->created_at?->timezone(\App\Models\RecursoInconformidad::ZONA_HORARIA)->format('d/m/Y H:i:s') }}
                            </span>
                        </div>
                        <p class="text-gray-200 whitespace-pre-line">{{ $entrada->detalle }}</p>
                        <p class="text-gray-400">
                            Estado: <strong class="text-emerald-300">{{ $entrada->estado_nuevo }}</strong>
                            @if ($entrada->estado_anterior)
                                (antes: {{ $entrada->estado_anterior }})
                            @endif
                            · Autor: {{ $entrada->usuario?->name ?? 'Sistema' }} ({{ $entrada->rol_usuario ?? 'N/D' }})
                        </p>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</main>
@endsection
