<?php

namespace App\Http\Controllers;

use App\Events\PeticionAutorizacionEvent;
use App\Models\PeticionAutorizacion;
use App\Services\PdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PeticionAutorizacionController extends Controller
{
    /**
     * Muestra la vista en tiempo real para supervisar, autorizar o rechazar peticiones de capturistas.
     */
    public function index()
    {
        return view('monitoreo.autorizaciones_tiempo_real');
    }

    /**
     * Muestra el historial completo y paginado de todas las autorizaciones realizadas (resueltas o todas).
     */
    public function historial(Request $request)
    {
        $estado = $request->input('estado', 'resueltas'); // 'resueltas' (autorizada+rechazada), 'autorizada', 'rechazada', 'pendiente', 'todas'
        $tipo = trim((string) $request->input('tipo_peticion', ''));
        $supervisorId = $request->input('supervisor_id');
        $fechaInicio = $request->input('fecha_inicio');
        $fechaFin = $request->input('fecha_fin');
        $buscar = trim((string) $request->input('buscar', ''));

        $query = PeticionAutorizacion::with(['solicitante:id,name,user,turno', 'supervisor:id,name,user'])
            ->orderByDesc('resuelto_en')
            ->orderByDesc('id');

        if ($estado === 'resueltas') {
            $query->whereIn('estado', ['autorizada', 'rechazada']);
        } elseif (in_array($estado, ['autorizada', 'rechazada', 'pendiente'], true)) {
            $query->where('estado', $estado);
        }

        if ($tipo !== '') {
            $query->where('tipo_peticion', $tipo);
        }

        if (!empty($supervisorId)) {
            $query->where('autorizado_por', (int) $supervisorId);
        }

        if (!empty($fechaInicio)) {
            $query->whereDate('created_at', '>=', $fechaInicio);
        }

        if (!empty($fechaFin)) {
            $query->whereDate('created_at', '<=', $fechaFin);
        }

        if ($buscar !== '') {
            $query->where(function ($q) use ($buscar) {
                $like = '%' . $buscar . '%';
                $q->where('archivo_nombre', 'like', $like)
                    ->orWhere('lote', 'like', $like)
                    ->orWhere('motivo', 'like', $like)
                    ->orWhere('comentario_resolucion', 'like', $like)
                    ->orWhere('accion_solicitada', 'like', $like)
                    ->orWhereHas('solicitante', function ($qs) use ($like) {
                        $qs->where('name', 'like', $like)->orWhere('user', 'like', $like);
                    })
                    ->orWhereHas('supervisor', function ($qs) use ($like) {
                        $qs->where('name', 'like', $like)->orWhere('user', 'like', $like);
                    });
            });
        }

        $peticiones = $query->paginate(30)->withQueryString();

        $tiposPeticion = PeticionAutorizacion::query()
            ->select('tipo_peticion')
            ->whereNotNull('tipo_peticion')
            ->where('tipo_peticion', '!=', '')
            ->distinct()
            ->orderBy('tipo_peticion')
            ->pluck('tipo_peticion');

        $supervisorIds = PeticionAutorizacion::query()
            ->whereNotNull('autorizado_por')
            ->distinct()
            ->pluck('autorizado_por');

        $supervisores = \App\Models\User::whereIn('id', $supervisorIds)
            ->orderBy('name')
            ->get(['id', 'name', 'user']);

        $resumen = [
            'autorizadas' => PeticionAutorizacion::where('estado', 'autorizada')->count(),
            'rechazadas'  => PeticionAutorizacion::where('estado', 'rechazada')->count(),
            'pendientes'  => PeticionAutorizacion::where('estado', 'pendiente')->count(),
            'total'       => PeticionAutorizacion::count(),
        ];

        return view('monitoreo.autorizaciones_historial', compact(
            'peticiones',
            'tiposPeticion',
            'supervisores',
            'resumen',
            'estado',
            'tipo',
            'supervisorId',
            'fechaInicio',
            'fechaFin',
            'buscar'
        ));
    }

    /**
     * Obtiene el listado de peticiones y KPIs en tiempo real.
     */
    public function listar(Request $request)
    {
        $estado = $request->input('estado');
        $tipo = $request->input('tipo_peticion');

        $query = PeticionAutorizacion::with(['solicitante:id,name,user,turno', 'supervisor:id,name,user'])
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN 0 ELSE 1 END")
            ->orderBy('id', 'desc');

        if (!empty($estado)) {
            $query->where('estado', $estado);
        }
        if (!empty($tipo)) {
            $query->where('tipo_peticion', $tipo);
        }

        $peticiones = $query->limit(200)->get()->map(function ($p) {
            return [
                'id'                    => $p->id,
                'user_id'               => $p->user_id,
                'capturista'            => $p->solicitante ? $p->solicitante->name : 'Capturista #' . $p->user_id,
                'usuario_login'         => $p->solicitante ? $p->solicitante->user : '-',
                'turno'                 => $p->solicitante ? $p->solicitante->turno : '-',
                'tipo_peticion'         => $p->tipo_peticion,
                'accion_solicitada'     => $p->accion_solicitada,
                'disco'                 => $p->disco ?: 'N/A',
                'lote'                  => $p->lote ?: 'N/A',
                'archivo_nombre'        => $p->archivo_nombre ?: '-',
                'ruta_origen'           => $p->ruta_origen,
                'ruta_destino'          => $p->ruta_destino,
                'paginas'               => $p->paginas,
                'hash'                  => $p->hash,
                'archivo_danado'        => (bool) $p->archivo_danado,
                'motivo'                => $p->motivo ?: 'Solicitud de autorización desde estación de captura',
                'estado'                => $p->estado,
                'supervisor'            => $p->supervisor ? $p->supervisor->name : null,
                'comentario_resolucion' => $p->comentario_resolucion,
                'creado_en'             => $p->created_at ? $p->created_at->format('Y-m-d H:i:s') : '-',
                'resuelto_en'           => $p->resuelto_en ? $p->resuelto_en->format('Y-m-d H:i:s') : null,
                'url_pdf'               => route('admin.autorizaciones.ver_pdf', $p->id),
            ];
        });

        $kpis = [
            'pendientes'  => PeticionAutorizacion::where('estado', 'pendiente')->count(),
            'autorizadas' => PeticionAutorizacion::where('estado', 'autorizada')->count(),
            'rechazadas'  => PeticionAutorizacion::where('estado', 'rechazada')->count(),
            'total'       => PeticionAutorizacion::count(),
        ];

        return response()->json([
            'ok'         => true,
            'peticiones' => $peticiones,
            'kpis'       => $kpis,
        ]);
    }

    /**
     * Endpoint invocado por el capturista cuando requiere autorización (ej. mover a inconsistencias, liberar lote, etc.).
     */
    public function solicitar(Request $request)
    {
        $usuario = Auth::user();
        $rutaOrigen = $request->input('ruta_origen');
        $rutaDestino = $request->input('ruta_destino');
        $inspeccion = PdfService::inspeccionarPdf($rutaOrigen ?: $rutaDestino);

        $peticion = PeticionAutorizacion::create([
            'user_id'           => $usuario ? $usuario->id : $request->input('user_id'),
            'tipo_peticion'     => $request->input('tipo_peticion', 'Inconsistencia'),
            'accion_solicitada' => $request->input('accion_solicitada', 'Mover a Inconsistencias'),
            'disco'             => $request->input('disco'),
            'lote'              => $request->input('lote'),
            'archivo_nombre'    => $request->input('archivo_nombre'),
            'ruta_origen'       => $rutaOrigen,
            'ruta_destino'      => $rutaDestino,
            'paginas'           => (int) $request->input('paginas', $inspeccion['paginas']),
            'hash'              => $request->input('hash', $inspeccion['hash']),
            'archivo_danado'    => (bool) $request->input('archivo_danado', $inspeccion['archivo_danado']),
            'motivo'            => $request->input('motivo', 'Solicitado por el capturista en estación de trabajo'),
            'estado'            => 'pendiente',
        ]);

        $payload = [
            'id'             => $peticion->id,
            'user_id'        => $peticion->user_id,
            'capturista'     => $usuario ? $usuario->name : 'Capturista',
            'tipo_peticion'  => $peticion->tipo_peticion,
            'archivo_nombre' => $peticion->archivo_nombre,
            'lote'           => $peticion->lote,
            'estado'         => 'pendiente',
        ];

        try {
            broadcast(new PeticionAutorizacionEvent('nueva_peticion', $payload));
        } catch (\Throwable $e) {
            // Continuar aunque el servidor WS local no esté corriendo
        }

        return response()->json([
            'ok'          => true,
            'peticion_id' => $peticion->id,
            'estado'      => $peticion->estado,
            'mensaje'     => 'Petición enviada al panel de supervisión en tiempo real.',
        ]);
    }

    /**
     * Consulta el estado actual de una petición específica (para el capturista que espera respuesta).
     */
    public function estado($id)
    {
        $peticion = PeticionAutorizacion::with('supervisor:id,name')->findOrFail($id);

        return response()->json([
            'ok'                    => true,
            'id'                    => $peticion->id,
            'estado'                => $peticion->estado,
            'supervisor'            => $peticion->supervisor?->name,
            'comentario_resolucion' => $peticion->comentario_resolucion,
            'resuelto_en'           => $peticion->resuelto_en?->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Autoriza o rechaza una petición en tiempo real y notifica por WebSocket al capturista.
     */
    public function resolver(Request $request, $id)
    {
        $request->validate([
            'decision'   => 'required|in:autorizada,rechazada',
            'comentario' => 'nullable|string|max:500',
        ]);

        $peticion = PeticionAutorizacion::findOrFail($id);
        $supervisor = Auth::user();

        $peticion->update([
            'estado'                => $request->input('decision'),
            'autorizado_por'        => $supervisor?->id,
            'comentario_resolucion' => $request->input('comentario'),
            'resuelto_en'           => now(),
        ]);

        $payload = [
            'id'                    => $peticion->id,
            'user_id'               => $peticion->user_id,
            'estado'                => $peticion->estado,
            'supervisor'            => $supervisor?->name ?? 'Supervisor',
            'comentario_resolucion' => $peticion->comentario_resolucion,
        ];

        try {
            broadcast(new PeticionAutorizacionEvent('peticion_resuelta', $payload));
        } catch (\Throwable $e) {
            // Continuar si el servidor WS no responde
        }

        return response()->json([
            'ok'       => true,
            'peticion' => $payload,
            'mensaje'  => $peticion->estado === 'autorizada'
                ? "Petición #{$peticion->id} AUTORIZADA en tiempo real."
                : "Petición #{$peticion->id} RECHAZADA.",
        ]);
    }

    /**
     * Sirve el PDF asociado a una petición de autorización para el modal visor:
     * 1) Caché SSD local (o by_hash), 2) Ruta física/VPN directa en servidor, 3) Descarga desde Stellum al caché SSD.
     */
    public function verPdf(int $id)
    {
        if (session()->isStarted()) {
            session()->save();
        }

        $peticion = PeticionAutorizacion::findOrFail($id);
        $rutaOrigen = trim((string) ($peticion->ruta_origen ?: $peticion->ruta_destino ?: ''));
        $nombre = trim((string) ($peticion->archivo_nombre ?: $peticion->lote ?: ('peticion_' . $id)));
        $sinExt = preg_replace('/\.pdf$/i', '', $nombre);
        $hash = trim((string) ($peticion->hash ?? ''));
        $indiceId = 0;

        // Resolver indice_pdf_id desde ruta_origen ('stellum:123'), archivos_sesiones o indice_archivos_pdfs local
        if (str_starts_with($rutaOrigen, 'stellum:')) {
            $indiceId = (int) substr($rutaOrigen, 8);
        }
        if ($indiceId <= 0 && \Illuminate\Support\Facades\Schema::hasTable('archivos_sesiones')) {
            $ses = \Illuminate\Support\Facades\DB::table('archivos_sesiones')
                ->where('user_id', $peticion->user_id)
                ->where(function ($q) use ($sinExt, $rutaOrigen, $hash) {
                    if ($sinExt !== '') {
                        $q->where('archivo_nombre', $sinExt);
                    }
                    if ($rutaOrigen !== '') {
                        $q->orWhere('ruta_origen', $rutaOrigen);
                    }
                    if ($hash !== '') {
                        $q->orWhere('hash_pdf', $hash);
                    }
                })
                ->orderByDesc('id')
                ->first(['indice_pdf_id', 'ruta_origen']);
            if ($ses) {
                $indiceId = (int) ($ses->indice_pdf_id ?? 0);
                if ($rutaOrigen === '' && !empty($ses->ruta_origen)) {
                    $rutaOrigen = (string) $ses->ruta_origen;
                }
            }
        }
        if ($indiceId <= 0 && \Illuminate\Support\Facades\Schema::hasTable('indice_archivos_pdfs')) {
            $idxRow = null;
            if ($sinExt !== '') {
                $idxRow = \Illuminate\Support\Facades\DB::table('indice_archivos_pdfs')
                    ->whereIn('nombre', [$sinExt, $sinExt . '.pdf', $sinExt . '.PDF'])
                    ->first(['id', 'ruta']);
            }
            if (!$idxRow && $hash !== '') {
                $idxRow = \Illuminate\Support\Facades\DB::table('indice_archivos_pdfs')
                    ->where('hash', $hash)
                    ->first(['id', 'ruta']);
            }
            if ($idxRow) {
                $indiceId = (int) $idxRow->id;
                if ($rutaOrigen === '' && !empty($idxRow->ruta)) {
                    $rutaOrigen = (string) $idxRow->ruta;
                }
            }
        }

        if (!str_ends_with(strtolower($nombre), '.pdf')) {
            $nombre .= '.pdf';
        }

        $headers = [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . basename($nombre) . '"',
            'Cache-Control'       => 'private, max-age=300',
        ];

        $cache = app(\App\Services\PdfCacheService::class);

        // 1. Caché SSD local (o hard-link por hash)
        if ($indiceId > 0) {
            $pathCache = $cache->existeEnCache($indiceId)
                ? $cache->rutaArchivo($indiceId)
                : $cache->vincularDesdeHash($indiceId, $hash ?: null);

            if ($pathCache && is_file($pathCache)) {
                $headers['X-Pdf-Origen'] = 'cache-ssd';
                if (config('services.stellum_bridge.pdf_cache_xaccel', false)) {
                    $headers['X-Accel-Redirect'] = '/_internal_pdf_cache/' . $indiceId . '.pdf';
                    return response('', 200, $headers);
                }
                return response()->file($pathCache, $headers);
            }
        }

        // 2. Ruta física local / SMB directa en servidor (verificación rápida 150ms)
        if ($rutaOrigen !== '' && !str_starts_with($rutaOrigen, 'stellum:')) {
            $accesible = true;
            if (preg_match('/^\\\\\\\\([^\\\\]+)\\\\/', $rutaOrigen, $m)) {
                $host = $m[1];
                $accesible = \Illuminate\Support\Facades\Cache::remember('smb_host_reachable_' . md5($host), 60, function () use ($host) {
                    $fp = @fsockopen($host, 445, $errno, $errstr, 0.15);
                    if ($fp) {
                        @fclose($fp);
                        return true;
                    }
                    return false;
                });
            }
            if ($accesible && @is_file($rutaOrigen) && @filesize($rutaOrigen) > 100) {
                $headers['X-Pdf-Origen'] = 'vpn-servidor';
                return response()->file($rutaOrigen, $headers);
            }
        }

        // 3. Descargar desde Stellum al caché SSD y servir
        if ($indiceId > 0) {
            @set_time_limit(240);
            $res = $cache->asegurarEnCache($indiceId, 180);
            if (!empty($res['ok']) && !empty($res['path']) && is_file($res['path'])) {
                $headers['X-Pdf-Origen'] = 'stellum-cache';
                if (config('services.stellum_bridge.pdf_cache_xaccel', false)) {
                    $headers['X-Accel-Redirect'] = '/_internal_pdf_cache/' . $indiceId . '.pdf';
                    return response('', 200, $headers);
                }
                return response()->file($res['path'], $headers);
            }
        }

        abort(404, 'No se pudo localizar el archivo PDF de esta petición.');
    }
}
