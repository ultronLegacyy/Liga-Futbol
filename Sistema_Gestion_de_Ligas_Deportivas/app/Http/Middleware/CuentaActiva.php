<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// Auditoría 07/12 (A4): el estatus se revisaba solo al iniciar sesión; una cuenta desactivada seguía con su sesión o con «Recordarme»
class CuentaActiva
{
    public const MENSAJE = 'Su cuenta no se encuentra activa en el sistema. Contacte a la administracion.';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = Auth::user();

        if ($usuario instanceof User && in_array($usuario->estatus, ['inactivo', 'suspendido'], true)) {
            // logout() también cambia el remember_token, así que la cookie de «Recordarme» deja de servir
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => self::MENSAJE], 401)
                : redirect()->route('login')->with('status', self::MENSAJE);
        }

        return $next($request);
    }
}
