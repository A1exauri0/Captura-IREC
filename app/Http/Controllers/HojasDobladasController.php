<?php

namespace App\Http\Controllers;

use App\Models\ArchivoSesion;
use App\Models\AuditoriaSellos;
use App\Models\Delegaciones;
use App\Services\PdfCacheService;
use App\Services\StellumBridgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class HojasDobladasController extends Controller
{
    /**
     * Directorio de staging donde se guardan los PDFs editados antes de reemplazar el definitivo.
     */
    private function dirPendientes(): string
    {
        $dir = storage_path('app/hojas-dobladas/pendientes');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /**
     * Directorio de respaldo para PDFs ya aplicados (trazabilidad).
     */
    private function dirAplicados(): string
    {
        $dir = storage_path('app/hojas-dobladas/aplicados');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    private function rutaStagingPdf(int $id): string
    {
        return $this->dirPendientes() . DIRECTORY_SEPARATOR . $id . '.pdf';
    }

    private function rutaStagingMeta(int $id): string
    {
        return $this->dirPendientes() . DIRECTORY_SEPARATOR . $id . '.json';
    }

    private function leerStagingMeta(int $id): ?array
    {
        $pdfPath = $this->rutaStagingPdf($id);
        if (!is_file($pdfPath) || (int) @filesize($pdfPath) < 100) {
            return null;
        }
        $metaPath = $this->rutaStagingMeta($id);
        $meta = [];
        if (is_file($metaPath)) {
            $decoded = json_decode((string) @file_get_contents($metaPath), true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }
        $meta['size_bytes'] = $meta['size_bytes'] ?? (int) @filesize($pdfPath);
        $meta['size_mb'] = round($meta['size_bytes'] / 1048576, 2);
        $meta['hash_nuevo'] = $meta['hash_nuevo'] ?? (string) @hash_file('sha256', $pdfPath);

        return $meta;
    }

    /**
     * Obtiene los códigos de catálogo correspondientes a "HOJAS DOBLADAS" (por defecto ['HD']).
     */
    private function codigosHojasDobladas(): array
    {
        $codigos = ['HD'];
        try {
            if (Schema::hasTable('catalogo_inconsistencias')) {
                $encontrados = DB::table('catalogo_inconsistencias')
                    ->whereRaw('LOWER(motivo_rechazo) LIKE ?', ['%hojas dobladas%'])
                    ->orWhereRaw('LOWER(motivo_rechazo) LIKE ?', ['%hoja doblada%'])
                    ->pluck('codigo')
                    ->filter()
                    ->map(fn ($c) => trim((string) $c))
                    ->all();
                $codigos = array_values(array_unique(array_merge($codigos, $encontrados)));
            }
        } catch (\Throwable $e) {
            // Fallback a ['HD']
        }

        return $codigos;
    }

    private function queryBaseHojasDobladas(array $codigosHd)
    {
        $usaTablaHija = Schema::hasTable('inconsistencias_sellos');

        return AuditoriaSellos::query()
            ->where(function ($sub) use ($codigosHd, $usaTablaHija) {
                $sub->whereIn('inconsistencia_codigo', $codigosHd)
                    ->orWhereRaw('LOWER(COALESCE(inconsistencia_comentario, "")) LIKE ?', ['%hojas dobladas%'])
                    ->orWhereRaw('LOWER(COALESCE(inconsistencia_comentario, "")) LIKE ?', ['%hoja doblada%']);
                if ($usaTablaHija) {
                    $sub->orWhereExists(function ($sq) use ($codigosHd) {
                        $sq->select(DB::raw(1))
                            ->from('inconsistencias_sellos as isel')
                            ->whereColumn('isel.auditoria_sello_id', 'auditoria_sellos.id')
                            ->whereIn('isel.codigo', $codigosHd);
                    });
                }
            });
    }

    /**
     * Lista las inconsistencias de "Hojas Dobladas" registradas en auditoria_sellos.
     */
    public function index(Request $request)
    {
        $estado = (string) $request->query('estado', 'pendiente');
        $delegacionId = $request->query('delegacion_id');
        $q = trim((string) $request->query('q', ''));
        $codigosHd = $this->codigosHojasDobladas();

        $baseQuery = $this->queryBaseHojasDobladas($codigosHd);

        $contadores = [
            'pendiente' => (clone $baseQuery)->where(function ($sub) {
                $sub->whereNull('inconsistencia_estado')->orWhere('inconsistencia_estado', 'pendiente');
            })->count(),
            'resuelta' => (clone $baseQuery)->where('inconsistencia_estado', 'resuelta')->count(),
            'total'    => (clone $baseQuery)->count(),
        ];

        $query = (clone $baseQuery)
            ->with(['usuario:id,name,user,turno', 'delegacion:id,nombre,clave'])
            ->orderByRaw("CASE WHEN inconsistencia_estado IS NULL OR inconsistencia_estado = 'pendiente' THEN 0 ELSE 1 END")
            ->orderByDesc('id');

        if ($estado === 'pendiente') {
            $query->where(function ($sub) {
                $sub->whereNull('inconsistencia_estado')->orWhere('inconsistencia_estado', 'pendiente');
            });
        } elseif ($estado === 'resuelta') {
            $query->where('inconsistencia_estado', 'resuelta');
        }

        if (!empty($delegacionId)) {
            $query->where('delegacion_id', (int) $delegacionId);
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $like = '%' . $q . '%';
                $sub->where('archivo_original', 'like', $like)
                    ->orWhere('archivo_nuevo', 'like', $like)
                    ->orWhere('lote', 'like', $like)
                    ->orWhere('hash', 'like', $like)
                    ->orWhere('inconsistencia_comentario', 'like', $like);
            });
        }

        $registros = $query->paginate(30)->withQueryString();
        $cache = app(PdfCacheService::class);

        $estadoPorId = [];
        $totalSubidosStaging = 0;
        $dirPend = $this->dirPendientes();
        foreach (glob($dirPend . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $fPend) {
            if (is_file($fPend) && (int) @filesize($fPend) >= 100) {
                $totalSubidosStaging++;
            }
        }

        foreach ($registros as $r) {
            $idxId = $this->resolverIndicePdfId($r);
            $enCache = $idxId > 0 && $cache->existeEnCache($idxId);
            $staging = $this->leerStagingMeta((int) $r->id);
            $estadoPorId[$r->id] = [
                'indice_pdf_id' => $idxId,
                'en_cache'      => $enCache,
                'staging'       => $staging,
            ];
        }

        $delegaciones = Delegaciones::where('estatus', 1)->orderBy('nombre')->get(['id', 'nombre', 'clave']);

        return view('calidad.revision_hojas_dobladas', compact(
            'registros',
            'contadores',
            'delegaciones',
            'estado',
            'delegacionId',
            'q',
            'codigosHd',
            'estadoPorId',
            'totalSubidosStaging'
        ));
    }

    /**
     * Pre-cachea en el SSD del servidor los PDFs de Hojas Dobladas en lotes cortos por petición
     * para evitar timeouts de PHP/Nginx y permitir barra de progreso en tiempo real.
     */
    public function cachearTodos(Request $request)
    {
        if ($request->hasSession()) {
            $request->session()->save();
        }
        @set_time_limit(180);

        $codigosHd = $this->codigosHojasDobladas();
        $estado = (string) $request->input('estado', 'pendiente');
        $maxPorLote = max(1, min(10, (int) $request->input('lote', 3)));
        $tiempoInicio = microtime(true);

        $query = $this->queryBaseHojasDobladas($codigosHd);
        if ($estado === 'pendiente') {
            $query->where(function ($sub) {
                $sub->whereNull('inconsistencia_estado')->orWhere('inconsistencia_estado', 'pendiente');
            });
        } elseif ($estado === 'resuelta') {
            $query->where('inconsistencia_estado', 'resuelta');
        }

        $registros = $query->orderByDesc('id')->get();
        $cache = app(PdfCacheService::class);

        // Deduplicar por indice_pdf_id para conocer el total real de archivos únicos
        $unicos = [];
        $sinIndice = 0;
        foreach ($registros as $reg) {
            $idxId = $this->resolverIndicePdfId($reg);
            if ($idxId <= 0) {
                $sinIndice++;
                continue;
            }
            if (!isset($unicos[$idxId])) {
                $unicos[$idxId] = $reg;
            }
        }

        $yaCacheados = 0;
        $descargadosEnLote = 0;
        $fallidosEnLote = 0;
        $pendientesRestantes = 0;

        foreach ($unicos as $idxId => $reg) {
            $hash = trim((string) ($reg->hash_nuevo ?: $reg->hash ?: ''));
            if ($cache->existeEnCache($idxId)) {
                $yaCacheados++;
                continue;
            }
            $vinculado = $cache->vincularDesdeHash($idxId, $hash ?: null);
            if ($vinculado && is_file($vinculado)) {
                $yaCacheados++;
                continue;
            }

            // Si ya cumplimos el cupo de descargas/copias de este lote o pasaron >25s, dejar el resto para la siguiente llamada
            if ($descargadosEnLote + $fallidosEnLote >= $maxPorLote || (microtime(true) - $tiempoInicio) >= 25.0) {
                $pendientesRestantes++;
                continue;
            }

            // 1. Ruta local/VPN del servidor -> copiar al caché SSD
            $rutaLocal = $this->resolverRutaDirectaServidor($reg->ruta_origen ?: $reg->ruta);
            if ($rutaLocal && $cache->reemplazarDesdeArchivo($idxId, $rutaLocal, $hash ?: null)) {
                $descargadosEnLote++;
                continue;
            }

            // 2. Descargar desde Stellum al caché SSD
            $res = $cache->asegurarEnCache($idxId, 90);
            if (!empty($res['ok']) && !empty($res['path']) && is_file($res['path'])) {
                $descargadosEnLote++;
            } else {
                $fallidosEnLote++;
            }
        }

        $totalUnicos = count($unicos);
        $cacheadosTotal = $yaCacheados + $descargadosEnLote;
        $terminado = ($pendientesRestantes === 0);

        return response()->json([
            'ok'                   => true,
            'terminado'            => $terminado,
            'total'                => $totalUnicos,
            'cacheados_total'      => $cacheadosTotal,
            'pendientes_restantes' => $pendientesRestantes,
            'ya_cacheados'         => $yaCacheados,
            'descargados'          => $descargadosEnLote,
            'fallidos'             => $fallidosEnLote + $sinIndice,
            'mensaje'              => $terminado
                ? "Caché completado: {$cacheadosTotal} de {$totalUnicos} PDF(s) listos en el servidor" . (($fallidosEnLote + $sinIndice) > 0 ? " ({$fallidosEnLote} fallidos, {$sinIndice} sin índice)." : '.')
                : "Cacheando... {$cacheadosTotal} / {$totalUnicos} listos ({$pendientesRestantes} pendientes).",
        ]);
    }

    /**
     * Sirve el PDF en línea para el modal visor (original o versión editada en staging con ?version=editado).
     */
    public function verPdf(Request $request, int $id)
    {
        if ($request->hasSession()) {
            $request->session()->save();
        }
        @set_time_limit(180);

        $reg = AuditoriaSellos::findOrFail($id);
        $nombre = $this->nombreArchivoPdf($reg);

        $headers = [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . basename($nombre) . '"',
            'Cache-Control'       => 'private, no-store, max-age=0',
        ];

        if ($request->query('version') === 'editado') {
            $stagingPath = $this->rutaStagingPdf($reg->id);
            if (is_file($stagingPath) && (int) @filesize($stagingPath) >= 100) {
                $headers['X-Pdf-Origen'] = 'staging-editado';
                return response()->file($stagingPath, $headers);
            }
            abort(404, 'No hay archivo editado en storage para este registro.');
        }

        $res = $this->obtenerArchivoFisicoOCache($reg);
        if ($res) {
            $headers['X-Pdf-Origen'] = $res['origen'];
            return response()->file($res['path'], $headers);
        }

        abort(404, 'No se pudo localizar el archivo PDF.');
    }

    /**
     * Descarga individual de un PDF (asegurando que quede en caché SSD del servidor).
     */
    public function descargarPdf(Request $request, int $id)
    {
        if ($request->hasSession()) {
            $request->session()->save();
        }
        @set_time_limit(180);

        $reg = AuditoriaSellos::findOrFail($id);
        $nombre = $this->nombreArchivoPdf($reg);

        if ($request->query('version') === 'editado') {
            $stagingPath = $this->rutaStagingPdf($reg->id);
            if (is_file($stagingPath)) {
                return response()->download($stagingPath, 'EDITADO_' . $nombre);
            }
            abort(404, 'No existe PDF editado en staging para descargar.');
        }

        $res = $this->obtenerArchivoFisicoOCache($reg);
        if (!$res) {
            abort(404, 'No se pudo localizar el archivo PDF para descarga.');
        }

        return response()->download($res['path'], $nombre);
    }

    /**
     * Descarga en un archivo ZIP todos los PDFs de Hojas Dobladas según los filtros activos.
     */
    public function descargarZip(Request $request)
    {
        if ($request->hasSession()) {
            $request->session()->save();
        }
        @set_time_limit(0);

        if (!class_exists(ZipArchive::class)) {
            abort(500, 'La extensión PHP ZipArchive no está habilitada en el servidor.');
        }

        $codigosHd = $this->codigosHojasDobladas();
        $estado = (string) $request->query('estado', 'pendiente');
        $delegacionId = $request->query('delegacion_id');
        $q = trim((string) $request->query('q', ''));

        $query = $this->queryBaseHojasDobladas($codigosHd)->orderByDesc('id');

        if ($estado === 'pendiente') {
            $query->where(function ($sub) {
                $sub->whereNull('inconsistencia_estado')->orWhere('inconsistencia_estado', 'pendiente');
            });
        } elseif ($estado === 'resuelta') {
            $query->where('inconsistencia_estado', 'resuelta');
        }
        if (!empty($delegacionId)) {
            $query->where('delegacion_id', (int) $delegacionId);
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $like = '%' . $q . '%';
                $sub->where('archivo_original', 'like', $like)
                    ->orWhere('archivo_nuevo', 'like', $like)
                    ->orWhere('lote', 'like', $like)
                    ->orWhere('hash', 'like', $like);
            });
        }

        $registros = $query->get();
        if ($registros->isEmpty()) {
            return redirect()->back()->with('error', 'No hay registros para descargar en ZIP.');
        }

        $tmpZip = tempnam(sys_get_temp_dir(), 'hd_zip_') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'No se pudo crear el archivo ZIP temporal.');
        }

        $nombresUsados = [];
        $agregados = 0;

        foreach ($registros as $reg) {
            $res = $this->obtenerArchivoFisicoOCache($reg);
            if (!$res || !is_file($res['path'])) {
                continue;
            }

            $baseName = $this->nombreArchivoPdf($reg);
            $entryName = $baseName;
            if (isset($nombresUsados[strtolower($entryName)])) {
                $sinExt = preg_replace('/\.pdf$/i', '', $baseName);
                $entryName = "{$sinExt}_ID{$reg->id}.pdf";
            }
            $nombresUsados[strtolower($entryName)] = true;

            $zip->addFile($res['path'], $entryName);
            // Los PDFs ya están comprimidos internamente: CM_STORE arma el ZIP 10x más rápido y casi sin CPU
            if (defined('ZipArchive::CM_STORE')) {
                $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
            }
            $agregados++;
        }

        $zip->close();

        if ($agregados === 0) {
            @unlink($tmpZip);
            return redirect()->back()->with('error', 'No se pudo localizar ningún archivo PDF físico para armar el ZIP.');
        }

        $zipFilename = 'hojas_dobladas_' . date('Ymd_His') . '.zip';

        return response()->download($tmpZip, $zipFilename)->deleteFileAfterSend(true);
    }

    /**
     * Sube un PDF editado a storage/app/hojas-dobladas/pendientes/ (staging) SIN reemplazar el definitivo todavía.
     */
    public function subirPdf(Request $request, int $id)
    {
        $request->validate([
            'pdf_file'      => 'required|file|max:204800', // 200 MB
            'observaciones' => 'nullable|string|max:500',
        ]);

        $reg = AuditoriaSellos::findOrFail($id);
        $uploaded = $request->file('pdf_file');
        $tempPath = $uploaded->getRealPath();

        if (!$tempPath || !is_file($tempPath) || @filesize($tempPath) < 100) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'El archivo subido está vacío o es inválido.',
            ], 422);
        }

        $fh = @fopen($tempPath, 'rb');
        $header = $fh ? (string) fread($fh, 5) : '';
        if ($fh) {
            fclose($fh);
        }
        if (!str_starts_with($header, '%PDF-')) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'El archivo subido no es un PDF válido.',
            ], 422);
        }

        $destPdf = $this->rutaStagingPdf($reg->id);
        if (!@copy($tempPath, $destPdf)) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'No se pudo guardar el PDF en storage.',
            ], 500);
        }

        $hashNuevo = (string) @hash_file('sha256', $destPdf);
        $sizeBytes = (int) @filesize($destPdf);
        $usuario = Auth::user();

        $meta = [
            'auditoria_id'   => $reg->id,
            'nombre_subido'  => $uploaded->getClientOriginalName(),
            'hash_nuevo'     => $hashNuevo,
            'size_bytes'     => $sizeBytes,
            'size_mb'        => round($sizeBytes / 1048576, 2),
            'observaciones'  => trim((string) $request->input('observaciones', '')),
            'subido_por_id'  => $usuario?->id,
            'subido_por'     => $usuario?->name ?? 'Usuario',
            'subido_en'      => now()->format('Y-m-d H:i:s'),
        ];
        @file_put_contents($this->rutaStagingMeta($reg->id), json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return response()->json([
            'ok'      => true,
            'meta'    => $meta,
            'mensaje' => 'PDF subido a storage correctamente. Revísalo y presiona "Aplicar y actualizar hash" cuando estés listo.',
        ]);
    }

    /**
     * Descarta un PDF subido en staging antes de aplicarlo.
     */
    public function descartarSubido(int $id)
    {
        AuditoriaSellos::findOrFail($id);
        $pdfPath = $this->rutaStagingPdf($id);
        $metaPath = $this->rutaStagingMeta($id);

        if (is_file($pdfPath)) {
            @unlink($pdfPath);
        }
        if (is_file($metaPath)) {
            @unlink($metaPath);
        }

        return response()->json([
            'ok'      => true,
            'mensaje' => 'Archivo subido descartado de storage.',
        ]);
    }

    /**
     * Aplica definitivamente el PDF subido en storage: reemplaza caché SSD / disco local / Stellum
     * y actualiza el hash SHA-256 en indice_archivos_pdfs, auditoria_sellos y archivos_sesiones.
     * Exclusivo para administradores (superadmin / administrador).
     */
    public function aplicar(Request $request, int $id)
    {
        $usuario = Auth::user();
        if (!$usuario || !$usuario->hasAnyRole(['superadmin', 'administrador'])) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'Acceso denegado. Solo los administradores pueden aplicar el reemplazo definitivo.',
            ], 403);
        }

        @set_time_limit(240);
        $reg = AuditoriaSellos::findOrFail($id);
        $marcarResuelta = $request->boolean('marcar_resuelta', true);
        $obsExtra = trim((string) $request->input('observaciones', ''));

        $resultado = $this->aplicarRegistroDesdeStaging($reg, $marcarResuelta, $obsExtra);
        if (!$resultado['ok']) {
            return response()->json($resultado, 422);
        }

        return response()->json($resultado);
    }

    /**
     * Aplica en lote todos los PDFs que actualmente estén subidos en staging.
     * Exclusivo para administradores (superadmin / administrador).
     */
    public function aplicarTodos(Request $request)
    {
        $usuario = Auth::user();
        if (!$usuario || !$usuario->hasAnyRole(['superadmin', 'administrador'])) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'Acceso denegado. Solo los administradores pueden aplicar reemplazos definitivos.',
            ], 403);
        }

        @set_time_limit(300);
        $marcarResuelta = $request->boolean('marcar_resuelta', true);
        $dirPend = $this->dirPendientes();

        $aplicados = 0;
        $errores = [];

        foreach (glob($dirPend . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $pdfPath) {
            if (!is_file($pdfPath)) {
                continue;
            }
            $id = (int) basename($pdfPath, '.pdf');
            if ($id <= 0) {
                continue;
            }
            $reg = AuditoriaSellos::find($id);
            if (!$reg) {
                continue;
            }
            $res = $this->aplicarRegistroDesdeStaging($reg, $marcarResuelta, '');
            if (!empty($res['ok'])) {
                $aplicados++;
            } else {
                $errores[] = "#{$id}: " . ($res['mensaje'] ?? 'Error');
            }
        }

        return response()->json([
            'ok'        => $aplicados > 0 || empty($errores),
            'aplicados' => $aplicados,
            'errores'   => $errores,
            'mensaje'   => "Se aplicaron {$aplicados} PDF(s) y se actualizaron sus hashes en indice_archivos_pdfs."
                . (!empty($errores) ? ' Errores: ' . implode(' | ', $errores) : ''),
        ]);
    }

    /**
     * Lógica interna para promover un archivo de staging a definitivo y actualizar hashes.
     */
    private function aplicarRegistroDesdeStaging(AuditoriaSellos $reg, bool $marcarResuelta = true, string $obsExtra = ''): array
    {
        $stagingPdf = $this->rutaStagingPdf($reg->id);
        if (!is_file($stagingPdf) || (int) @filesize($stagingPdf) < 100) {
            return [
                'ok'      => false,
                'mensaje' => 'No hay ningún PDF editado subido en storage para este registro.',
            ];
        }

        $meta = $this->leerStagingMeta($reg->id) ?? [];
        $usuario = Auth::user();
        $hashNuevo = (string) @hash_file('sha256', $stagingPdf);
        $hashAnterior = trim((string) ($reg->hash_nuevo ?: $reg->hash ?: $reg->hash_anterior ?: ''));
        $indiceIdPrincipal = $this->resolverIndicePdfId($reg);
        $rutaOrigen = trim((string) ($reg->ruta_origen ?: $reg->ruta ?: ''));

        $indiceIdsGrupo = [];
        $rutasGrupo = [];
        if ($indiceIdPrincipal > 0) {
            $indiceIdsGrupo[] = $indiceIdPrincipal;
        }
        if ($rutaOrigen !== '') {
            $rutasGrupo[] = $rutaOrigen;
        }

        if (Schema::hasTable('indice_archivos_pdfs')) {
            $filasIndice = DB::table('indice_archivos_pdfs')
                ->where(function ($q) use ($indiceIdPrincipal, $hashAnterior) {
                    if ($indiceIdPrincipal > 0) {
                        $q->where('id', $indiceIdPrincipal);
                    }
                    if ($hashAnterior !== '') {
                        $q->orWhere('hash', $hashAnterior);
                    }
                })
                ->get(['id', 'ruta', 'hash']);

            foreach ($filasIndice as $fi) {
                $indiceIdsGrupo[] = (int) $fi->id;
                if (!empty($fi->ruta)) {
                    $rutasGrupo[] = (string) $fi->ruta;
                }
                if ($hashAnterior === '' && !empty($fi->hash)) {
                    $hashAnterior = trim((string) $fi->hash);
                }
            }
        }

        $indiceIdsGrupo = array_values(array_unique(array_filter($indiceIdsGrupo)));
        $rutasGrupo = array_values(array_unique(array_filter($rutasGrupo)));

        // 1. Actualizar hash en indice_archivos_pdfs local
        $actualizadosIndice = 0;
        if (Schema::hasTable('indice_archivos_pdfs') && (!empty($indiceIdsGrupo) || $hashAnterior !== '')) {
            $qIdx = DB::table('indice_archivos_pdfs')->where(function ($q) use ($indiceIdsGrupo, $hashAnterior) {
                if (!empty($indiceIdsGrupo)) {
                    $q->whereIn('id', $indiceIdsGrupo);
                }
                if ($hashAnterior !== '') {
                    $q->orWhere('hash', $hashAnterior);
                }
            });

            $updateIndice = ['hash' => $hashNuevo];
            if (Schema::hasColumn('indice_archivos_pdfs', 'updated_at')) {
                $updateIndice['updated_at'] = now();
            }
            $actualizadosIndice = $qIdx->update($updateIndice);
        }

        // 2. Propagar a Stellum si el puente está configurado
        $reemplazadosStellum = 0;
        try {
            if (trim((string) config('services.stellum_bridge.url', '')) !== '') {
                $binario = (string) @file_get_contents($stagingPdf);
                $bridge = app(StellumBridgeService::class);
                $respStellum = $bridge->rotarPdfPorHash([
                    'hash_anterior'  => $hashAnterior,
                    'indice_pdf_ids' => $indiceIdsGrupo,
                    'pagina'         => 1,
                    'grados'         => 0,
                    'pdf_base64'     => base64_encode($binario),
                ]);
                if (!empty($respStellum['ok'])) {
                    $reemplazadosStellum = (int) ($respStellum['archivos_rotados'] ?? $respStellum['registros_bd'] ?? 0);
                    if (!empty($respStellum['ids']) && is_array($respStellum['ids'])) {
                        $indiceIdsGrupo = array_values(array_unique(array_merge(
                            $indiceIdsGrupo,
                            array_map('intval', $respStellum['ids'])
                        )));
                    }
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('HojasDobladasController::aplicar Stellum: ' . $e->getMessage());
        }

        // 3. Reemplazar en caché SSD local
        $cache = app(PdfCacheService::class);
        $reemplazadosCache = 0;
        foreach ($indiceIdsGrupo as $idCache) {
            if ($idCache > 0 && $cache->reemplazarDesdeArchivo((int) $idCache, $stagingPdf, $hashNuevo)) {
                $reemplazadosCache++;
            }
        }

        // 4. Reemplazar en rutas físicas locales/VPN escribibles
        $reemplazadosLocal = 0;
        $escritos = [];
        foreach ($rutasGrupo as $rl) {
            $destLocal = $this->resolverRutaDirectaServidor($rl);
            if ($destLocal && is_writable($destLocal) && !isset($escritos[$destLocal])) {
                if (@copy($stagingPdf, $destLocal)) {
                    $escritos[$destLocal] = true;
                    $reemplazadosLocal++;
                }
            }
        }

        // 5. Actualizar auditoria_sellos y archivos_sesiones
        $ahora = now();
        $obs = $obsExtra !== '' ? $obsExtra : trim((string) ($meta['observaciones'] ?? ''));
        $nota = 'PDF de hoja doblada reemplazado por ' . ($usuario?->name ?? 'Usuario') . ($obs !== '' ? " — {$obs}" : '');

        $rowsAud = DB::table('auditoria_sellos')
            ->where(function ($q) use ($reg, $indiceIdsGrupo, $hashAnterior) {
                $q->where('id', $reg->id);
                if (!empty($indiceIdsGrupo)) {
                    $q->orWhereIn('indice_pdf_id', $indiceIdsGrupo);
                }
                if ($hashAnterior !== '') {
                    $q->orWhere('hash', $hashAnterior)
                      ->orWhere('hash_anterior', $hashAnterior);
                }
            })
            ->get(['id', 'hash_anterior', 'detalles', 'inconsistencia_comentario']);

        foreach ($rowsAud as $ra) {
            $detPrev = trim((string) ($ra->detalles ?? ''));
            $updateAud = [
                'hash_anterior' => $ra->hash_anterior ?: ($hashAnterior ?: null),
                'hash_nuevo'    => $hashNuevo,
                'hash'          => $hashNuevo,
                'detalles'      => trim($detPrev !== '' ? ($detPrev . ' | ' . $nota) : $nota),
                'updated_at'    => $ahora,
            ];

            if ((int) $ra->id === (int) $reg->id && $marcarResuelta) {
                $puedeMarcarAudResuelta = true;
                if (Schema::hasTable('inconsistencias_sellos')) {
                    $codigosHd = $this->codigosHojasDobladas();
                    DB::table('inconsistencias_sellos')
                        ->where('auditoria_sello_id', $reg->id)
                        ->whereIn('codigo', $codigosHd)
                        ->update(['estado' => 'resuelta', 'updated_at' => $ahora]);

                    $quedanOtrasPendientes = DB::table('inconsistencias_sellos')
                        ->where('auditoria_sello_id', $reg->id)
                        ->where('estado', '!=', 'resuelta')
                        ->exists();
                    if ($quedanOtrasPendientes) {
                        $puedeMarcarAudResuelta = false;
                    }
                }
                if ($puedeMarcarAudResuelta) {
                    $updateAud['inconsistencia_estado'] = 'resuelta';
                }
                if ($obs !== '') {
                    $comPrev = trim((string) ($ra->inconsistencia_comentario ?? ''));
                    $updateAud['inconsistencia_comentario'] = trim($comPrev !== '' ? ($comPrev . ' | ' . $obs) : $obs);
                }
            }

            DB::table('auditoria_sellos')->where('id', $ra->id)->update($updateAud);
        }

        if (Schema::hasTable('archivos_sesiones') && (!empty($indiceIdsGrupo) || $hashAnterior !== '')) {
            ArchivoSesion::where(function ($q) use ($indiceIdsGrupo, $hashAnterior) {
                if (!empty($indiceIdsGrupo)) {
                    $q->whereIn('indice_pdf_id', $indiceIdsGrupo);
                }
                if ($hashAnterior !== '') {
                    $q->orWhere('hash_pdf', $hashAnterior)
                      ->orWhere('hash_anterior', $hashAnterior);
                }
            })->update([
                'hash_anterior' => DB::raw("COALESCE(hash_anterior, '" . addslashes($hashAnterior) . "')"),
                'hash_nuevo'    => $hashNuevo,
                'hash_pdf'      => $hashNuevo,
            ]);
        }

        // 6. Archivar el archivo de staging en aplicados/ y limpiar pendientes/
        $backupPath = $this->dirAplicados() . DIRECTORY_SEPARATOR . $reg->id . '_' . date('Ymd_His') . '.pdf';
        @rename($stagingPdf, $backupPath);
        if (is_file($this->rutaStagingMeta($reg->id))) {
            @unlink($this->rutaStagingMeta($reg->id));
        }

        return [
            'ok'                            => true,
            'hash_anterior'                 => $hashAnterior ?: null,
            'hash_nuevo'                    => $hashNuevo,
            'registros_indice_actualizados' => $actualizadosIndice,
            'reemplazados_cache'            => $reemplazadosCache,
            'reemplazados_local'            => $reemplazadosLocal,
            'reemplazados_stellum'          => $reemplazadosStellum,
            'mensaje'                       => 'PDF aplicado correctamente y hash actualizado en indice_archivos_pdfs.',
        ];
    }

    /**
     * Obtiene la ruta física del PDF asegurando su almacenamiento en caché SSD del servidor cuando hay indice_pdf_id.
     *
     * @return array{path:string,origen:string}|null
     */
    private function obtenerArchivoFisicoOCache(AuditoriaSellos $reg): ?array
    {
        $indiceId = $this->resolverIndicePdfId($reg);
        $rutaOrigen = trim((string) ($reg->ruta_origen ?: $reg->ruta ?: ''));
        $hash = trim((string) ($reg->hash_nuevo ?: $reg->hash ?: ''));
        $cache = app(PdfCacheService::class);

        // 1. Caché SSD local (o hard-link por hash)
        if ($indiceId > 0) {
            $pathCache = $cache->existeEnCache($indiceId)
                ? $cache->rutaArchivo($indiceId)
                : $cache->vincularDesdeHash($indiceId, $hash ?: null);

            if ($pathCache && is_file($pathCache)) {
                return ['path' => $pathCache, 'origen' => 'cache-ssd'];
            }
        }

        // 2. Ruta directa local / SMB / VPN_PDF_ROOT (y guardarlo en caché SSD si tenemos indiceId)
        $rutaLocal = $this->resolverRutaDirectaServidor($rutaOrigen);
        if ($rutaLocal) {
            if ($indiceId > 0 && $cache->reemplazarDesdeArchivo($indiceId, $rutaLocal, $hash ?: null)) {
                return ['path' => $cache->rutaArchivo($indiceId), 'origen' => 'cache-ssd'];
            }
            return ['path' => $rutaLocal, 'origen' => 'vpn-servidor'];
        }

        // 3. Descargar desde Stellum al caché SSD
        if ($indiceId > 0) {
            $res = $cache->asegurarEnCache($indiceId, 180);
            if (!empty($res['ok']) && !empty($res['path']) && is_file($res['path'])) {
                return ['path' => $res['path'], 'origen' => 'stellum-cache'];
            }
        }

        return null;
    }

    private function nombreArchivoPdf(AuditoriaSellos $reg): string
    {
        $nombre = trim((string) ($reg->archivo_original ?: $reg->archivo_nuevo ?: ('hoja_doblada_' . $reg->id)));
        $nombre = basename(str_replace('\\', '/', $nombre));
        if (!str_ends_with(strtolower($nombre), '.pdf')) {
            $nombre .= '.pdf';
        }

        return $nombre;
    }

    private function resolverIndicePdfId(AuditoriaSellos $reg): int
    {
        if (!empty($reg->indice_pdf_id)) {
            return (int) $reg->indice_pdf_id;
        }
        $rutaOrigen = trim((string) ($reg->ruta_origen ?: $reg->ruta ?: ''));
        if (str_starts_with($rutaOrigen, 'stellum:')) {
            return (int) substr($rutaOrigen, 8);
        }
        if (Schema::hasTable('indice_archivos_pdfs')) {
            $hash = trim((string) ($reg->hash_nuevo ?: $reg->hash ?: ''));
            if ($hash !== '') {
                $idByHash = DB::table('indice_archivos_pdfs')->where('hash', $hash)->value('id');
                if ($idByHash) {
                    return (int) $idByHash;
                }
            }
            $nom = trim((string) ($reg->archivo_original ?: ''));
            $sinExt = preg_replace('/\.pdf$/i', '', $nom);
            if ($sinExt !== '') {
                $idByNom = DB::table('indice_archivos_pdfs')
                    ->whereIn('nombre', [$sinExt, $sinExt . '.pdf', $sinExt . '.PDF'])
                    ->value('id');
                if ($idByNom) {
                    return (int) $idByNom;
                }
            }
        }

        return 0;
    }

    private function resolverRutaDirectaServidor(?string $rutaOrigen): ?string
    {
        if (!$rutaOrigen || str_starts_with($rutaOrigen, 'stellum:')) {
            return null;
        }
        $puedeProbarUnc = true;
        if (preg_match('/^\\\\\\\\([^\\\\]+)\\\\/', $rutaOrigen, $m)) {
            $host = $m[1];
            $puedeProbarUnc = (bool) \Illuminate\Support\Facades\Cache::remember('smb_reachable_' . md5($host), 60, function () use ($host) {
                $fp = @fsockopen($host, 445, $errno, $errstr, 0.15);
                if ($fp) {
                    fclose($fp);
                    return true;
                }
                return false;
            });
        }
        if ($puedeProbarUnc && @is_file($rutaOrigen) && @is_readable($rutaOrigen)) {
            return $rutaOrigen;
        }
        $vpnRoot = rtrim((string) env('VPN_PDF_ROOT', ''), '/\\');
        if ($vpnRoot !== '') {
            $rel = preg_replace('#^\\\\\\\\[^\\\\]+\\\\[^\\\\]+\\\\?#', '', $rutaOrigen);
            $cand = $vpnRoot . DIRECTORY_SEPARATOR . str_replace(['\\', '/'], DIRECTORY_SEPARATOR, ltrim((string) $rel, '\\/'));
            if (@is_file($cand) && @is_readable($cand)) {
                return $cand;
            }
        }

        return null;
    }
}
