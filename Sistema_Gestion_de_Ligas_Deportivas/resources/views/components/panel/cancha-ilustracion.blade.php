@props(['nombre' => ''])
{{-- Ilustración de una cancha para el catálogo: pasto con líneas y un tono estable calculado del nombre. Decorativa --}}
@php
    $semilla = crc32((string) $nombre);
    $verde = ['#2e9a4b', '#2f8f57', '#3a9e3f', '#278a5b'][$semilla % 4];
    $claro = ['#37ab56', '#38a063', '#45ae49', '#2f9a66'][$semilla % 4];
    $gradas = $semilla % 2 === 0;
@endphp
<svg viewBox="0 0 320 180" preserveAspectRatio="xMidYMid slice" {{ $attributes->merge(['class' => 'cancha-ilustracion']) }} aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="cielo-{{ $semilla }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7cc6ff"/><stop offset="1" stop-color="#dbeeff"/></linearGradient>
    </defs>
    <rect width="320" height="180" fill="url(#cielo-{{ $semilla }})"/>
    @if ($gradas)
        <rect x="0" y="34" width="320" height="26" fill="#1f5eff"/>
        <rect x="0" y="46" width="320" height="14" fill="#c81e3a"/>
    @else
        <path d="M0 58 C60 30 120 44 170 36 S280 28 320 46 V62 H0Z" fill="#5aa35c"/>
    @endif
    <path d="M0 58 H320 V180 H0Z" fill="{{ $verde }}"/>
    @for ($i = 0; $i < 6; $i++)
        <path d="M{{ -40 + $i * 70 }} 180 L{{ 20 + $i * 60 }} 58 H{{ 50 + $i * 60 }} L{{ 0 + $i * 70 }} 180Z" fill="{{ $claro }}"/>
    @endfor
    <g fill="none" stroke="#fff" stroke-width="2.5" opacity=".9">
        <path d="M40 170 L80 70 H240 L280 170Z"/>
        <path d="M60 120 H260"/>
        <ellipse cx="160" cy="120" rx="34" ry="13"/>
    </g>
    <rect x="148" y="62" width="24" height="10" fill="none" stroke="#fff" stroke-width="2"/>
</svg>
