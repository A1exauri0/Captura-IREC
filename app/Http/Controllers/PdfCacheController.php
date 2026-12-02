<?php

namespace App\Http\Controllers;

use App\Models\ArchivoSesion;
use App\Services\PdfCacheService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PdfCacheController extends Controller
{
    public function __construct(private PdfCacheService $cache)
    {
    }

    /**
     * Vista exclusiva para administradores (superadmin / administrador):
     * Panel de monitoreo y control del caché SSD de PDFs y precarga ordenada según IndiceArchivosBridgeController.
     */
    public function index()
    {
        $stats = $this->cache->estadisticas();
        $semaforo = $this->cache->estadoSemaforo();
        $config = [
            'max_concurrent' => (int) config('services.stellum_bridge.pdf_cache_max_concurrent', 3),
            'timeout'        => (int) config('services.stellum_bridge.pdf_download_timeout', 240),
            'low_speed_kb'   => round(((int) config('services.stellum_bridge.pdf_low_speed_limit', 10240)) / 1024, 1),
            'low_speed_time' => (int) config('services.stellum_bridge.pdf_low_speed_time', 45),
            'xaccel'         => (bool) config('services.stellum_bridge.pdf_cache_xaccel', false),
            'prefetch_buf'   => (int) config('services.stellum_bridge.pdf_prefetch_buf', 60),
            'ttl_h'          => (int) config('services.stellum_bridge.pdf_cache_ttl_h', 12),
            'bridge_url'     => (string) config('services.stellum_bridge.url', ''),
        ];

        return view('configuracion.cache_pdfs_index', compact('stats', 'semaforo', 'config'));
    }

    /**
     * Devuelve el estado completo en JSON: estadísticas de disco, semáforo en vivo,
     * próximos PDFs en el orden exacto de IndiceArchivosBridgeController y listado de archivos en disco.
     */
    public function estado(Request $request)
    {
        $limite = min(max((int) $request->query('limite', 60), 10), 500);
        $tipo   = (string) $request->query('tipo', 'sellos');

        $stats    = $this->cache->estadisticas();
        $semaforo = $this->cache->estadoSemaforo();
        $enDisco  = $this->cache->listarArchivosEnDisco();
        $proximos = $this->cache->obtenerProximosCandidatosOrdenados($limite, $tipo);

        $itemsProximos = $proximos['items'] ?? [];
        $listosEnCache = count(array_filter($itemsProximos, fn ($it) => !empty($it['en_cache'])));

        $porcentajeDisco = $stats['max_mb'] > 0
            ? min(100, round(($stats['total_mb'] / $stats['max_mb']) * 100, 1))
            : 0;

        $indiceLocal = app(\App\Services\IndicePdfLocalService::class);
        $resumenIndice = $indiceLocal->estaActivo()
            ? $indiceLocal->resumenEstadisticas($tipo)
            : null;

        return response()->json([
            'ok'               => true,
            'stats'            => array_merge($stats, ['porcentaje' => $porcentajeDisco]),
            'semaforo'         => $semaforo,
            'stellum_ok'       => (bool) ($proximos['ok'] ?? false),
            'stellum_error'    => $proximos['error'] ?? null,
            'indice_local'     => $indiceLocal->estaActivo(),
            'resumen_proximos' => [
                'total'              => count($itemsProximos),
                'en_cache'           => $listosEnCache,
                'pendientes'         => max(0, count($itemsProximos) - $listosEnCache),
                'pendientes_totales' => $resumenIndice['pendientes'] ?? null,
                'trabajados'         => $resumenIndice['trabajados'] ?? null,
                'asignados'          => $resumenIndice['asignados'] ?? null,
            ],
            'proximos'         => $itemsProximos,
            'en_disco'         => $enDisco,
        ]);
    }

    /**
     * Re-cachea (o cachea si no existía) un PDF específico por su indice_pdf_id.
     */
    public function recachear(Request $request, int $id)
    {
        if ($id <= 0) {
            return response()->json(['ok' => false, 'mensaje' => 'ID de PDF inválido.'], 422);
        }

        if ($this->cache->esExcluidoDeCache($id)) {
            return response()->json([
                'ok'      => false,
                'id'      => $id,
                'mensaje' => "El PDF #{$id} está marcado con para_trabajar = 0 y no se cacheará.",
            ], 422);
        }

        $forzar = $request->boolean('forzar', true);
        if ($forzar) {
            $this->cache->eliminarDeCache($id);
        }

        $timeout = max(30, (int) config('services.stellum_bridge.pdf_download_timeout', 240));
        @set_time_limit($timeout + 30);

        $inicio = microtime(true);
        $res = $this->cache->asegurarEnCache($id, $timeout);
        $elapsed = round(microtime(true) - $inicio, 2);

        if (!$res['ok']) {
            return response()->json([
                'ok'      => false,
                'id'      => $id,
                'status'  => $res['status'] ?? 502,
                'mensaje' => $res['error'] ?? 'No se pudo descargar el PDF desde Stellum.',
            ], in_array((int) ($res['status'] ?? 502), [404, 502, 504], true) ? (int) $res['status'] : 502);
        }

        return response()->json([
            'ok'      => true,
            'id'      => $id,
            'cached'  => (bool) ($res['cached'] ?? false),
            'bytes'   => (int) ($res['bytes'] ?? 0),
            'mb'      => round(((int) ($res['bytes'] ?? 0)) / 1048576, 2),
            'elapsed' => $elapsed,
            'mensaje' => "PDF #{$id} cacheado correctamente (" . round(((int) ($res['bytes'] ?? 0)) / 1048576, 2) . " MB en {$elapsed}s).",
        ]);
    }

    /**
     * Elimina un archivo PDF específico del caché en disco (protege PDFs actualmente en_captura salvo forzar=true).
     */
    public function eliminarArchivo(Request $request, int $id)
    {
        if ($id <= 0) {
            return response()->json(['ok' => false, 'mensaje' => 'ID inválido.'], 422);
        }

        $enCaptura = (Schema::hasTable('archivos_sesiones')
            && ArchivoSesion::where('indice_pdf_id', $id)->where('estado', 'en_captura')->exists())
            || (app(\App\Services\IndicePdfLocalService::class)->estaActivo()
                && \App\Models\IndiceArchivoPdf::where('id', $id)->where('trabajado', 0)->whereNotNull('asignado_a')->exists());

        if ($enCaptura && !$request->boolean('forzar', false)) {
            return response()->json([
                'ok'      => false,
                'mensaje' => "El PDF #{$id} está actualmente en captura activa y no se eliminó.",
            ], 409);
        }

        $this->cache->eliminarDeCache($id);

        return response()->json([
            'ok'      => true,
            'id'      => $id,
            'mensaje' => "PDF #{$id} eliminado del caché en disco.",
        ]);
    }

    /**
     * Ejecuta purga estándar de excedentes, completados (>1h), expirados por TTL y temporales huérfanos.
     */
    public function purgar()
    {
        $res = $this->cache->purgarExcedentes();

        return response()->json([
            'ok'      => true,
            'resultado' => $res,
            'mensaje' => "Purga completada: {$res['deleted']} archivo(s) eliminados ({$res['freed_mb']} MB liberados).",
        ]);
    }

    /**
     * Limpia todos los PDFs en disco que NO estén en una sesión activa de captura.
     */
    public function limpiarTodo()
    {
        $res = $this->cache->limpiarTodosNoActivos();

        return response()->json([
            'ok'        => true,
            'resultado' => $res,
            'mensaje'   => "Limpieza completada: {$res['deleted']} PDF(s) eliminados ({$res['freed_mb']} MB liberados). {$res['skipped_active']} activo(s) en captura protegidos.",
        ]);
    }
}
