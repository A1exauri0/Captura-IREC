<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class BloquearSoloAsistenciaMiddleware
{
    /**
     * Determina si el usuario tiene perfil exclusivo de "Solo Asistencia"
     * (sin ningún otro rol operativo o administrativo).
     */
    public static function esSoloAsistencia($user): bool
    {
        if (!$user || !method_exists($user, 'hasRole')) {
            return false;
        }

        if (!$user->hasRole('Solo Asistencia')) {
            return false;
        }

        // Si posee algún otro rol además de "Solo Asistencia", prevalece su rol operativo/administrativo
        $otrosRoles = $user->getRoleNames()
            ->filter(fn ($r) => strcasecmp(trim((string) $r), 'Solo Asistencia') !== 0);

        return $otrosRoles->isEmpty();
    }

    /**
     * Impide que usuarios con rol exclusivo "Solo Asistencia" accedan a cualquier ruta web.
     * Sus cuentas existen únicamente para registro de huella y chequeo biométrico de asistencia.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (self::esSoloAsistencia($user)) {
            Auth::logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            $mensaje = 'Tu cuenta es de Solo Asistencia (registro biométrico de huella) y no tiene acceso al sistema web.';

            if ($request->expectsJson() || $request->ajax() || !$request->isMethod('GET')) {
                return response()->json([
                    'ok'    => false,
                    'error' => $mensaje,
                ], 403);
            }

            return redirect()->route('login')->withErrors(['login' => $mensaje]);
        }

        return $next($request);
    }
}
