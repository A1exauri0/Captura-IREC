<?php

namespace App\Http\Controllers;

use App\Models\ReporteError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReporteErrorController extends Controller
{
    /**
     * Guarda un reporte de error enviado desde la estación de captura.
     */
    public function store(Request $request)
    {
        $request->validate([
            'tipo_error'    => 'required|string|max:80',
            'descripcion'   => 'required|string|max:2000',
            'error_tecnico' => 'nullable|string|max:4000',
            'url_actual'    => 'nullable|string|max:500',
            'delegacion_id' => 'nullable|integer',
        ]);

        $usuario = Auth::user();

        $reporte = ReporteError::create([
            'user_id'       => $usuario?->id,
            'delegacion_id' => $request->input('delegacion_id') ?: null,
            'tipo_error'    => trim((string) $request->input('tipo_error')),
            'descripcion'   => trim((string) $request->input('descripcion')),
            'error_tecnico' => trim((string) $request->input('error_tecnico', '')) ?: null,
            'url_actual'    => trim((string) $request->input('url_actual', '')) ?: null,
            'estado'        => 'pendiente',
        ]);

        return response()->json([
            'ok'      => true,
            'id'      => $reporte->id,
            'mensaje' => "Reporte #{$reporte->id} enviado correctamente. Gracias por informar el error.",
        ]);
    }

    /**
     * Listado de errores reportados por los capturistas para revisión de administración.
     */
    public function index(Request $request)
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']),
            403,
            'Acceso exclusivo para Administradores y Supervisores.'
        );

        $estado = trim((string) $request->query('estado', ''));
        $buscar = trim((string) $request->query('buscar', ''));

        $query = ReporteError::with(['usuario:id,name,user,turno', 'delegacion:id,nombre', 'atendidoPor:id,name'])
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN 0 WHEN estado = 'en_revision' THEN 1 ELSE 2 END")
            ->orderByDesc('id');

        if ($estado !== '' && in_array($estado, ['pendiente', 'en_revision', 'resuelto'], true)) {
            $query->where('estado', $estado);
        }

        if ($buscar !== '') {
            $like = '%' . $buscar . '%';
            $query->where(function ($q) use ($like) {
                $q->where('tipo_error', 'like', $like)
                    ->orWhere('descripcion', 'like', $like)
                    ->orWhere('error_tecnico', 'like', $like)
                    ->orWhereHas('usuario', function ($qu) use ($like) {
                        $qu->where('name', 'like', $like)->orWhere('user', 'like', $like);
                    });
            });
        }

        $reportes = $query->paginate(30)->appends($request->query());

        $kpis = [
            'pendientes'  => ReporteError::where('estado', 'pendiente')->count(),
            'en_revision' => ReporteError::where('estado', 'en_revision')->count(),
            'resueltos'   => ReporteError::where('estado', 'resuelto')->count(),
            'total'       => ReporteError::count(),
        ];

        return view('monitoreo.reportes_errores', compact('reportes', 'kpis', 'estado', 'buscar'));
    }

    /**
     * Actualiza el estado y notas administrativas de un reporte de error.
     */
    public function actualizar(Request $request, int $id)
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']),
            403
        );

        $request->validate([
            'estado'      => 'required|in:pendiente,en_revision,resuelto',
            'notas_admin' => 'nullable|string|max:1000',
        ]);

        $reporte = ReporteError::findOrFail($id);
        $reporte->update([
            'estado'       => $request->input('estado'),
            'notas_admin'  => trim((string) $request->input('notas_admin', '')) ?: null,
            'atendido_por' => $usuario->id,
            'atendido_en'  => now(),
        ]);

        return back()->with('success', "Reporte #{$reporte->id} actualizado a '{$reporte->estado}'.");
    }
}
