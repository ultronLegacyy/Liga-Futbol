@extends('documentos._base')

{{-- HU-068: programación, tabla o boletín en carta vertical (RNF-11), con el membrete de los documentos oficiales --}}
@section('documento')
    <h1>{{ $documento['titulo'] }}</h1>
    <p class="sub">{{ $documento['subtitulo'] }}</p>

    @forelse ($documento['secciones'] as $seccion)
        <h2>{{ $seccion['titulo'] }}</h2>
        <table class="tabla">
            <thead>
                <tr>
                    @foreach ($seccion['columnas'] as $columna)
                        <th @class(['num' => $columna['numero'] ?? false]) style="width: {{ $columna['ancho'] }}%;">{{ $columna['titulo'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($seccion['filas'] as $fila)
                    <tr>
                        @foreach ($fila as $i => $valor)
                            @php
                                $columna = $seccion['columnas'][$i] ?? [];
                            @endphp
                            <td @class(['num' => $columna['numero'] ?? false])>@if ($columna['negrita'] ?? false)<b>{{ $valor }}</b>@else{{ $valor }}@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="vacio">{{ $documento['vacio'] }}</p>
    @endforelse

    <p class="sub" style="margin-top: 16px;">Información oficial de la Liga, la misma que se publica en el portal público.</p>
@endsection
