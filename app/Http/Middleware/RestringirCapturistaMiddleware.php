<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestringirCapturistaMiddleware
{
    /**
     * Bloquea el acceso de usuarios con rol exclusivo de Captura a cualquier ruta
     * o endpoint fuera de la Estación de Captura (/captura/*).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->hasRole('Captura') && !$user->hasAnyRole(['superadmin', 'administrador'])) {
            // Para peticiones API/AJAX o mutaciones (POST/PUT/PATCH/DELETE), responder 403 estricto
            if ($request->expectsJson() || $request->ajax() || !$request->isMethod('GET')) {
                return response()->json([
                    'ok' => false,
                    'error' => 'Acceso denegado. Tu perfil de Capturista solo tiene permiso para la Estación de Captura.',
                ], 403);
            }

            // Para navegación GET directa a URLs administrativas, redirigir a la Estación de Captura
            return redirect()->route('admin.captura.index');
        }

        // Validador - IREC: puede acceder al módulo de Muestreo (/admin/muestreo* y /validador-muestreo*) y al Buscador de Sellos (/admin/buscador-indice-pdfs*)
        if ($user && $user->hasRole('Validador - IREC') && !$user->hasAnyRole(['superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS'])) {
            $esRutaPermitidaVal = $request->is('admin/muestreo')
                || $request->is('admin/muestreo/*')
                || $request->is('admin/buscador-indice-pdfs')
                || $request->is('admin/buscador-indice-pdfs/*');
            if (!$esRutaPermitidaVal) {
                if ($request->expectsJson() || $request->ajax() || !$request->isMethod('GET')) {
                    return response()->json([
                        'ok' => false,
                        'error' => 'Acceso denegado. Tu perfil Validador - IREC solo tiene permiso para Muestreo y Buscador de PDFs.',
                    ], 403);
                }
                return redirect()->route('validador.muestreo.index');
            }
        }

        // Estadísticas: solo puede visualizar Dashboard Avance Global, Indicadores KPI, Productividad y Gestión de Muestreo (solo lectura)
        if ($user && $user->hasRole('Estadísticas') && !$user->hasAnyRole(['superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS'])) {
            $esRutaPermitidaEst =
                $request->is('admin/dashboard-avance')
                || $request->is('admin/dashboard-avance/datos')
                || $request->is('admin/sellos/avance')
                || $request->is('admin/sellos/productividad')
                || $request->is('admin/sellos/dashboard')
                || $request->is('admin/sellos/descargar-excel')
                || $request->is('admin/sellos/descargar-excel*')
                || $request->is('admin/registros/descargar-excel-general')
                || ($request->isMethod('GET') && (
                    $request->is('admin/muestreo')
                    || $request->is('admin/muestreo/excel-todos')
                    || $request->is('admin/muestreo/*/excel')
                    || $request->is('admin/muestreo/*/detalle')
                    || $request->is('admin/muestreo/archivo/*/ver-pdf')
                ));

            if (!$esRutaPermitidaEst) {
                if ($request->expectsJson() || $request->ajax() || !$request->isMethod('GET')) {
                    return response()->json([
                        'ok' => false,
                        'error' => 'Acceso denegado. Tu perfil Estadísticas es únicamente de consulta.',
                    ], 403);
                }
                return redirect()->route('admin.dashboard.avance');
            }
        }

        return $next($request);
    }
}
