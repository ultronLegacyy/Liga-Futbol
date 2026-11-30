<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>@yield('title', 'Sistema de Gestión de Ligas Deportivas')</title>
    {{-- Mismo Tailwind por CDN que el resto del panel: el proyecto no compila assets con Vite --}}
    <script src="https://cdn.tailwindcss.com"></script>
</head>
{{-- HU-082: pantalla sin el menú del panel, para la cuenta obligada que todavía no activa el segundo factor --}}
<body class="bg-gray-900 text-gray-100 min-h-screen flex items-center justify-center p-6">
    <main class="w-full max-w-md">
        @yield('content')
    </main>
</body>
</html>
