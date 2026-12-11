@props(['nombre' => '', 'tamano' => 78])
{{--
    Escudo de equipo del rediseño (prototipo aprobado para presentar, 10/12/2026): mientras los clubes no suban su
    logo, cada equipo tiene un escudo inventado pero estable, calculado de su nombre: una de cuatro formas (franja con
    estrella, rayas con balón, medallón con pico y escudo con galón) y dos colores. SVG en línea, decorativo.
--}}
@php
    $semilla = crc32((string) $nombre);
    $tono = $semilla % 360;
    $forma = intdiv($semilla, 360) % 4;
    $color = "hsl({$tono} 68% 38%)";
    $acento = ['#ffffff', '#ffb020', '#7cc6ff', '#0d1220'][intdiv($semilla, 1440) % 4];
    $alto = (int) round($tamano * 64 / 64);
@endphp
<svg viewBox="0 0 64 64" width="{{ $tamano }}" height="{{ $alto }}" {{ $attributes->merge(['class' => 'escudo-svg']) }} aria-hidden="true" focusable="false">
    @if ($forma === 0)
        <path d="M32 3 57 11v19c0 15-11 25-25 31C18 55 7 45 7 30V11Z" fill="{{ $color }}" stroke="#fff" stroke-width="3"/>
        <path d="M7 30 57 18v12c0 3-.4 5.5-1 8L9 49c-1.3-6-2-12-2-19Z" fill="{{ $acento }}" opacity=".92"/>
        <path d="m32 22 3 6 6.5 1-4.7 4.5 1.1 6.5L32 37l-5.9 3 1.1-6.5L22.5 29l6.5-1Z" fill="#fff" stroke="{{ $color }}" stroke-width="1"/>
    @elseif ($forma === 1)
        <path d="M32 3 57 11v19c0 15-11 25-25 31C18 55 7 45 7 30V11Z" fill="{{ $color }}" stroke="#fff" stroke-width="3"/>
        <path d="M20 7h8v52c-3-1.3-5.6-2.8-8-4.6ZM36 7h8v47.4c-2.4 1.8-5 3.3-8 4.6Z" fill="{{ $acento }}" opacity=".9"/>
        <circle cx="32" cy="30" r="10" fill="#fff"/>
        <path d="m32 23 4.5 3.3-1.7 5.3h-5.6l-1.7-5.3Z" fill="#0d1220"/>
    @elseif ($forma === 2)
        <circle cx="32" cy="32" r="29" fill="{{ $color }}" stroke="#fff" stroke-width="3"/>
        <circle cx="32" cy="32" r="20" fill="none" stroke="{{ $acento }}" stroke-width="5"/>
        <path d="M20 38 32 18l12 20Z" fill="#fff"/>
        <path d="M26 38 32 28l6 10Z" fill="{{ $color }}"/>
    @else
        <path d="M10 8h44v26c0 14-10 22-22 27C20 56 10 48 10 34Z" fill="{{ $color }}" stroke="#fff" stroke-width="3"/>
        <path d="m10 22 22 14 22-14v9L32 45 10 31Z" fill="{{ $acento }}" opacity=".92"/>
        <path d="M22 14h20l-3 5H25Z" fill="#fff"/>
    @endif
</svg>
