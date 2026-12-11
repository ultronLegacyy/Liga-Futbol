<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Iniciar sesión | Liga Municipal de Fútbol</title>

    <style>
        :root {
            --fondo: #101512;
            --tarjeta: #191f1b;
            --verde: #176b45;
            --verde-hover: #238658;
            --verde-claro: #8bd6a9;
            --borde: #303a33;
            --texto: #f3f6f3;
            --texto-secundario: #a4afa7;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: "Segoe UI", Arial, sans-serif;
            color: var(--texto);
            background:
                radial-gradient(
                    ellipse at 50% 0%,
                    rgba(35, 134, 88, 0.16),
                    transparent 55%
                ),
                var(--fondo);
        }

        .login-wrapper {
            width: 100%;
            max-width: 410px;
        }

        .brand {
            margin-bottom: 28px;
            text-align: center;
        }

        .brand-mark {
            width: 46px;
            height: 46px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(80, 177, 123, 0.55);
            border-radius: 14px;
            color: var(--verde-claro);
            background: rgba(35, 134, 88, 0.12);
            font-size: 23px;
            font-weight: 700;
        }

        .brand h1 {
            margin: 0 0 8px;
            font-size: 23px;
            font-weight: 650;
            letter-spacing: -0.5px;
        }

        .brand p {
            margin: 0;
            color: var(--texto-secundario);
            font-size: 13px;
            line-height: 1.6;
        }

        .login-card {
            padding: 30px;
            border: 1px solid var(--borde);
            border-radius: 14px;
            background: var(--tarjeta);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.22);
        }

        .section-heading {
            margin-bottom: 25px;
        }

        .section-heading h2 {
            margin: 0 0 7px;
            font-size: 20px;
            font-weight: 600;
        }

        .section-heading p {
            margin: 0;
            color: var(--texto-secundario);
            font-size: 13px;
            line-height: 1.6;
        }

        .alert {
            margin-bottom: 20px;
            padding: 12px 14px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.5;
        }

        .alert-status {
            color: #a8edc2;
            border: 1px solid #285c40;
            background: #172d20;
        }

        .alert-danger {
            color: #ffb4b4;
            border: 1px solid #693737;
            background: #301c1c;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            color: #e4eae5;
            font-size: 13px;
            font-weight: 600;
        }

        .input-wrap {
            position: relative;
        }

        .form-control {
            width: 100%;
            min-height: 46px;
            padding: 12px 13px;
            border: 1px solid #3b463e;
            border-radius: 8px;
            outline: none;
            color: var(--texto);
            background: #111713;
            font-family: inherit;
            font-size: 14px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .form-control::placeholder {
            color: #77847a;
        }

        .form-control:focus {
            border-color: #47a874;
            box-shadow: 0 0 0 3px rgba(71, 168, 116, 0.13);
        }

        .password-input {
            padding-right: 78px;
        }

        .toggle-password {
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);
            padding: 5px 0;
            border: 0;
            color: var(--verde-claro);
            background: transparent;
            font-family: inherit;
            font-size: 12px;
            cursor: pointer;
        }

        .toggle-password:hover {
            color: #ffffff;
        }

        .form-options {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin: 3px 0 23px;
        }

        .enlace-olvide {
            color: var(--verde-claro);
            font-size: 13px;
            text-decoration: underline;
            border-radius: 4px;
        }

        .enlace-olvide:hover {
            color: var(--texto);
        }

        .remember {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: var(--texto-secundario);
            font-size: 13px;
            cursor: pointer;
        }

        .remember input {
            width: 15px;
            height: 15px;
            margin: 0;
            accent-color: var(--verde-hover);
            cursor: pointer;
        }

        .btn-submit {
            width: 100%;
            min-height: 47px;
            padding: 12px;
            border: 1px solid #278456;
            border-radius: 8px;
            color: #ffffff;
            background: var(--verde);
            font-family: inherit;
            font-size: 14px;
            font-weight: 650;
            cursor: pointer;
            transition: background 0.2s, transform 0.2s;
        }

        .btn-submit:hover {
            background: var(--verde-hover);
        }

        .btn-submit:active {
            transform: scale(0.99);
        }

        .btn-submit:focus-visible,
        .toggle-password:focus-visible,
        .enlace-olvide:focus-visible {
            outline: 2px solid var(--verde-claro);
            outline-offset: 3px;
        }

        .footer {
            margin-top: 23px;
            color: #7e8a81;
            text-align: center;
            font-size: 11px;
            letter-spacing: 0.5px;
        }

        .footer span {
            color: #4eaf79;
        }

        @media (max-width: 480px) {
            body {
                padding: 18px;
            }

            .login-card {
                padding: 24px 20px;
            }

            .brand h1 {
                font-size: 21px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                transition: none !important;
            }
        }
        /*
         * Estilo del portal público (azul marino, eléctrico y celeste): fondo de cancha en degradado azul, tarjeta
         * blanca y botón azul. Va al final para ganar a las reglas de arriba sin cambiar el formulario.
         */
        :root {
            --fondo: #082a86;
            --tarjeta: #ffffff;
            --verde: #1f5eff;
            --verde-hover: #1650d8;
            --verde-claro: #1650d8;
            --borde: #e1e6f2;
            --texto: #0d1220;
            --texto-secundario: #4b5568;
        }

        body {
            position: relative;
            overflow-x: hidden;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            color: #fff;
            background: radial-gradient(60rem 30rem at 80% 10%, #3b7bff, rgba(31, 94, 255, 0)), linear-gradient(160deg, #1f5eff 0%, #0b33a8 55%, #061f66 100%);
        }

        /* Líneas de cancha de fondo, decorativas */
        body::before {
            content: "";
            position: fixed;
            inset: 6vh 6vw;
            border: 3px solid rgba(255, 255, 255, .1);
            border-radius: 12px;
            background:
                radial-gradient(circle at 50% 50%, transparent 0 88px, rgba(255, 255, 255, .1) 89px 92px, transparent 93px),
                linear-gradient(90deg, transparent calc(50% - 1.5px), rgba(255, 255, 255, .1) calc(50% - 1.5px) calc(50% + 1.5px), transparent calc(50% + 1.5px));
            pointer-events: none;
        }

        .login-wrapper { position: relative; max-width: 420px; }

        .brand-mark {
            width: 64px;
            height: 64px;
            border: 0;
            border-radius: 20px;
            background: rgba(255, 255, 255, .14);
        }

        .brand-mark svg { width: 40px; height: 40px; }

        .brand h1 {
            color: #fff;
            font-family: "Barlow Condensed", "Roboto Condensed", "Arial Narrow", Impact, sans-serif;
            font-size: 34px;
            font-style: italic;
            font-weight: 800;
            letter-spacing: 0;
            line-height: 1;
            text-transform: uppercase;
        }

        .brand p { color: #cfe0ff; }

        .login-card {
            border: 0;
            border-radius: 28px;
            color: var(--texto);
            box-shadow: 0 30px 60px -28px rgba(0, 0, 0, .55);
        }

        .section-heading h2 { color: #082a86; font-size: 22px; font-weight: 800; }

        .form-label { color: var(--texto); }

        .form-control {
            min-height: 50px;
            border: 1px solid #dfe5f3;
            border-radius: 14px;
            color: var(--texto);
            background: #f3f6fd;
        }

        .form-control::placeholder { color: #6b7385; }

        .form-control:focus { border-color: #1f5eff; background: #fff; box-shadow: 0 0 0 4px rgba(31, 94, 255, .18); }

        .toggle-password, .enlace-olvide { color: #1650d8; }

        .remember { color: var(--texto-secundario); }

        .btn-submit {
            min-height: 52px;
            border-radius: 16px;
            color: #fff;
            background: linear-gradient(150deg, #1f5eff, #082a86);
            box-shadow: 0 18px 30px -18px rgba(8, 42, 134, .9);
        }

        .btn-submit:hover { background: linear-gradient(150deg, #2a63f0, #0b33a8); }

        .alert-status { color: #0b6b47; border-color: #b6e6cf; background: #e3f6ee; }
        .alert-danger { color: #a3140b; border-color: #f5c2bd; background: #fde4e2; }

        .footer, .footer span { color: #cfe0ff; }
    </style>
</head>

<body>
    <main class="login-wrapper">

        <header class="brand">
            <div class="brand-mark" aria-hidden="true"><svg viewBox="0 0 40 40"><path d="M6 30 L20 8 L26 8 L14 30Z" fill="#fff"/><path d="M16 32 L28 14 L34 14 L24 32Z" fill="#7cc6ff"/></svg></div>

            <h1>Liga Municipal de Fútbol</h1>

            <p>Sistema de Gestión de Ligas Deportivas</p>
        </header>

        <section class="login-card">

            <div class="section-heading">
                <h2>Bienvenido</h2>

                <p>
                    Ingresa tus credenciales para acceder al sistema.
                </p>
            </div>

            {{-- Mensajes de estado --}}
            @if (session('status'))
                <div class="alert alert-status" role="status">
                    {{ session('status') }}
                </div>
            @endif

            {{-- Indicador de sesión activa para usuarios autenticados --}}
            @auth
                <div class="alert alert-status" role="status" style="margin-bottom: 20px;">
                    <div>Sesión activa como <strong>{{ auth()->user()->name }}</strong>.</div>
                    <div style="margin-top: 6px;">
                        <a href="{{ auth()->user() instanceof \App\Models\User ? auth()->user()->rutaInicio() : url('/') }}" style="color: var(--verde-claro); font-weight: 600; text-decoration: underline;">
                            Ir a mi panel &rarr;
                        </a>
                    </div>
                </div>
            @endauth

            {{-- Errores de validación o autenticación --}}
            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            {{-- Autenticación real de Laravel Fortify --}}
            <form method="POST" action="{{ route('login') }}">
                @csrf

                <div class="form-group">
                    <label for="email" class="form-label">
                        Correo electrónico
                    </label>

                    <input
                        id="email"
                        type="email"
                        name="email"
                        value="{{ old('email') }}"
                        class="form-control"
                        placeholder="nombre@correo.com"
                        required
                        autofocus
                        autocomplete="username"
                        inputmode="email"
                        autocapitalize="none"
                        spellcheck="false"
                    >
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">
                        Contraseña
                    </label>

                    <div class="input-wrap">
                        <input
                            id="password"
                            type="password"
                            name="password"
                            class="form-control password-input"
                            placeholder="Ingresa tu contraseña"
                            required
                            autocomplete="current-password"
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            id="togglePassword"
                            aria-controls="password"
                            aria-pressed="false"
                        >
                            Mostrar
                        </button>
                    </div>
                </div>

                <div class="form-options">
                    <label class="remember" for="remember">
                        <input
                            id="remember"
                            type="checkbox"
                            name="remember"
                            value="1"
                        >

                        Recordar mi sesión
                    </label>

                    {{-- Recuperación de contraseña por correo (HU-003) --}}
                    <a href="{{ route('password.request') }}" class="enlace-olvide">¿Olvidaste tu contraseña?</a>
                </div>

                <button type="submit" class="btn-submit">
                    Iniciar sesión
                </button>
            </form>

            {{-- Portal público (HU-062): la programación se consulta sin cuenta --}}
            <p style="margin: 1.25rem 0 0; text-align: center;">
                <a href="{{ route('portal.programacion') }}" class="enlace-olvide">Consultar la programación de partidos sin iniciar sesión</a>
            </p>

        </section>

        <footer class="footer">
            GESTIÓN DEPORTIVA <span>·</span> ACCESO AUTORIZADO
        </footer>

    </main>

    <script>
        (() => {
            const passwordInput = document.getElementById('password');
            const togglePassword = document.getElementById('togglePassword');

            if (!passwordInput || !togglePassword) {
                return;
            }

            togglePassword.addEventListener('click', () => {
                const mostrar = passwordInput.type === 'password';

                passwordInput.type = mostrar ? 'text' : 'password';
                togglePassword.textContent = mostrar ? 'Ocultar' : 'Mostrar';
                togglePassword.setAttribute('aria-pressed', String(mostrar));
            });
        })();
    </script>
</body>
</html>