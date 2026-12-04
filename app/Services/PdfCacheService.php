<?php

namespace App\Services;

use App\Events\PdfCacheActualizadoEvent;
use App\Models\ArchivoSesion;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PdfCacheService
{
    public function __construct(private StellumBridgeService $bridge)
    {
    }

    public function directorio(): string
    {
        $dir = (string) config('services.stellum_bridge.pdf_cache_dir', storage_path('app/pdf-cache'));
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return rtrim($dir, '/\\');
    }

    public function rutaArchivo(int $indiceId): string
    {
        return $this->directorio() . DIRECTORY_SEPARATOR . $indiceId . '.pdf';
    }

    public function directorioPorHash(): string
    {
        $dir = $this->directorio() . DIRECTORY_SEPARATOR . 'by_hash';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    public function normalizarHash(?string $hash): ?string
    {
        $h = strtolower(trim((string) $hash));

        return preg_match('/^[a-f0-9]{64}$/', $h) ? $h : null;
    }

    public function rutaPorHash(?string $hash): ?string
    {
        $h = $this->normalizarHash($hash);

        return $h ? ($this->directorioPorHash() . DIRECTORY_SEPARATOR . $h . '.pdf') : null;
    }

    public function existeEnCache(int $indiceId): bool
    {
        $path = $this->rutaArchivo($indiceId);

        return is_file($path) && (int) @filesize($path) > 100;
    }

    /**
     * Resuelve el SHA-256 conocido para un indice_pdf_id (pasado por parámetro o consultado en archivos_sesiones).
     */
    private function resolverHashConocido(int $indiceId, ?string $hashEsperado = null): ?string
    {
        $h = $this->normalizarHash($hashEsperado);
        if ($h !== null) {
            return $h;
        }

        if ($indiceId > 0 && Schema::hasTable('archivos_sesiones')) {
            $hashBd = ArchivoSesion::where('indice_pdf_id', $indiceId)
                ->whereNotNull('hash_pdf')
                ->where('hash_pdf', '!=', '')
                ->latest('id')
                ->value('hash_pdf');

            $h = $this->normalizarHash($hashBd);
            if ($h !== null) {
                return $h;
            }
        }

        if ($indiceId > 0 && Schema::hasTable('auditoria_sellos')) {
            $regAud = \Illuminate\Support\Facades\DB::table('auditoria_sellos')
                ->where('indice_pdf_id', $indiceId)
                ->latest('id')
                ->first(['hash_nuevo', 'hash']);

            if ($regAud) {
                $h = $this->normalizarHash($regAud->hash_nuevo ?? $regAud->hash ?? null);
                if ($h !== null) {
                    return $h;
                }
            }
        }

        return null;
    }

    /**
     * Crea un hard-link (sin ocupar espacio extra en SSD, con fallback a copy) hacia un archivo ya cacheado.
     */
    private function vincularArchivoFisico(string $origen, string $destino): bool
    {
        if (!is_file($origen) || (int) @filesize($origen) <= 100) {
            return false;
        }
        if (is_file($destino)) {
            @unlink($destino);
        }
        if (@link($origen, $destino)) {
            @chmod($destino, 0664);

            return true;
        }
        if (@copy($origen, $destino)) {
            @chmod($destino, 0664);

            return true;
        }

        return false;
    }

    /**
     * Intenta satisfacer $indiceId instantáneamente (0 bytes de red) desde by_hash/{sha256}.pdf
     * o desde otro indice_pdf_id en caché que comparta exactamente el mismo hash_pdf.
     */
    public function vincularDesdeHash(int $indiceId, ?string $hashEsperado = null): ?string
    {
        $hash = $this->resolverHashConocido($indiceId, $hashEsperado);
        if ($hash === null) {
            return null;
        }

        $finalPath = $this->rutaArchivo($indiceId);
        $hashPath = $this->rutaPorHash($hash);

        if ($hashPath && is_file($hashPath) && (int) @filesize($hashPath) > 100) {
            if ($this->vincularArchivoFisico($hashPath, $finalPath)) {
                @touch($finalPath);
                $this->marcarEstadoCacheado($indiceId, true);

                return $finalPath;
            }
        }

        // Respaldo: buscar si algún hermano en archivos_sesiones con el mismo hash_pdf ya existe en disco
        if (Schema::hasTable('archivos_sesiones')) {
            $hermanos = ArchivoSesion::where('hash_pdf', $hash)
                ->whereNotNull('indice_pdf_id')
                ->where('indice_pdf_id', '!=', $indiceId)
                ->distinct()
                ->pluck('indice_pdf_id');

            foreach ($hermanos as $hermanoId) {
                $hermanoId = (int) $hermanoId;
                if ($hermanoId > 0 && $this->existeEnCache($hermanoId)) {
                    $hermanoPath = $this->rutaArchivo($hermanoId);
                    if ($hashPath && !is_file($hashPath)) {
                        $this->vincularArchivoFisico($hermanoPath, $hashPath);
                    }
                    if ($this->vincularArchivoFisico($hashPath && is_file($hashPath) ? $hashPath : $hermanoPath, $finalPath)) {
                        @touch($finalPath);
                        $this->marcarEstadoCacheado($indiceId, true);

                        return $finalPath;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Registra un archivo recién descargado en by_hash/{sha256}.pdf usando directamente el hash
     * ya existente en Stellum / archivos_sesiones (sin recalcular SHA-256 del archivo salvo que venga vacío),
     * y vincula automáticamente otros indice_pdf_id en sesión que compartan ese mismo hash.
     */
    public function registrarPorHash(int $indiceId, string $finalPath, ?string $hashConocido = null): ?string
    {
        if (!is_file($finalPath) || (int) @filesize($finalPath) <= 100) {
            return null;
        }

        // Priorizar el hash que ya traen los PDFs desde Stellum / archivos_sesiones (0 ms, sin re-hashear)
        $hashNorm = $this->resolverHashConocido($indiceId, $hashConocido);
        if ($hashNorm === null) {
            $hashNorm = $this->normalizarHash(@hash_file('sha256', $finalPath) ?: null);
        }
        if ($hashNorm === null) {
            return null;
        }

        $hashPath = $this->rutaPorHash($hashNorm);
        if ($hashPath && (!is_file($hashPath) || (int) @filesize($hashPath) <= 100)) {
            $this->vincularArchivoFisico($finalPath, $hashPath);
        }

        // Propagar al instante (hard-link 0 ms) a hermanos en sesión activa y en indice_archivos_pdfs que compartan el mismo hash
        $idsPropagar = [];
        if (Schema::hasTable('archivos_sesiones')) {
            $idsPropagar = ArchivoSesion::where('hash_pdf', $hashNorm)
                ->whereNotNull('indice_pdf_id')
                ->where('indice_pdf_id', '!=', $indiceId)
                ->distinct()
                ->pluck('indice_pdf_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }
        if (Schema::hasTable('indice_archivos_pdfs')) {
            $hermanosIndice = \App\Models\IndiceArchivoPdf::where('hash', $hashNorm)
                ->where('trabajado', 0)
                ->where('id', '!=', $indiceId)
                ->limit(10)
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();
            $idsPropagar = array_values(array_unique(array_merge($idsPropagar, $hermanosIndice)));
        }

        $idsCacheados = [$indiceId];
        foreach ($idsPropagar as $hermanoId) {
            if ($hermanoId > 0 && !$this->esExcluidoDeCache($hermanoId)) {
                if (!$this->existeEnCache($hermanoId)) {
                    if ($this->vincularArchivoFisico($hashPath && is_file($hashPath) ? $hashPath : $finalPath, $this->rutaArchivo($hermanoId))) {
                        $idsCacheados[] = $hermanoId;
                    }
                } else {
                    $idsCacheados[] = $hermanoId;
                }
            }
        }
        $this->marcarEstadoCacheado($idsCacheados, true);

        return $hashNorm;
    }

    /**
     * Reemplaza de forma segura un archivo en caché (por ejemplo tras rotar físicamente una página),
     * rompiendo primero cualquier hard-link previo para nunca mutar by_hash/{hash_anterior}.pdf.
     */
    public function reemplazarDesdeArchivo(int $indiceId, string $archivoNuevoPath, ?string $hashNuevo = null): bool
    {
        if ($indiceId <= 0 || !is_file($archivoNuevoPath)) {
            return false;
        }

        $destino = $this->rutaArchivo($indiceId);
        // Romper hard-link previo ANTES de escribir para no alterar el archivo del hash anterior
        if (is_file($destino)) {
            @unlink($destino);
        }

        $hashNorm = $this->normalizarHash($hashNuevo) ?: $this->normalizarHash(@hash_file('sha256', $archivoNuevoPath) ?: null);
        $hashPath = $hashNorm ? $this->rutaPorHash($hashNorm) : null;

        if ($hashPath) {
            if (!is_file($hashPath)) {
                @copy($archivoNuevoPath, $hashPath);
                @chmod($hashPath, 0664);
            }
            if ($this->vincularArchivoFisico($hashPath, $destino)) {
                return true;
            }
        }

        if (@copy($archivoNuevoPath, $destino)) {
            @chmod($destino, 0664);

            return true;
        }

        return false;
    }

    /**
     * Adquiere uno de los N slots globales de descarga concurrente hacia Stellum (semáforo vía flock)
     * priorizando peticiones en vivo de capturistas ($prioridadAlta = true) sobre el prefetch en segundo plano.
     *
     * @return resource|null
     */
    private function adquirirSlotDescarga(int $maxWaitSeconds = 180, bool $prioridadAlta = true)
    {
        $maxSlots = max(1, (int) config('services.stellum_bridge.pdf_cache_max_concurrent', 1));
        $dir = $this->directorio();
        $deadline = microtime(true) + max(5, $maxWaitSeconds);

        // Bandera por proceso para indicar al prefetch que hay un capturista en vivo esperando turno
        $prioFlag = $prioridadAlta
            ? ($dir . DIRECTORY_SEPARATOR . 'priority_wait_' . getmypid() . '_' . uniqid() . '.flag')
            : null;
        if ($prioFlag !== null) {
            @touch($prioFlag);
        }

        // Orden aleatorio inicial para repartir equitativamente los slots entre procesos
        $indices = range(0, $maxSlots - 1);
        shuffle($indices);

        try {
            while (true) {
                // Si es prefetch en segundo plano y hay al menos un capturista esperando, ceder el paso
                if (!$prioridadAlta && $this->hayCapturistaEsperando()) {
                    if (microtime(true) >= $deadline) {
                        return null;
                    }
                    usleep(350_000);
                    continue;
                }

                foreach ($indices as $slot) {
                    $slotPath = $dir . DIRECTORY_SEPARATOR . 'download_slot_' . $slot . '.lock';
                    $fp = @fopen($slotPath, 'c+');
                    if (!$fp) {
                        continue;
                    }
                    if (@flock($fp, LOCK_EX | LOCK_NB)) {
                        return $fp;
                    }
                    @fclose($fp);
                }

                if (microtime(true) >= $deadline) {
                    return null;
                }

                usleep($prioridadAlta ? 100_000 : 250_000);
            }
        } finally {
            if ($prioFlag !== null) {
                @unlink($prioFlag);
            }
        }
    }

    /**
     * Indica si hay algún capturista en vivo esperando adquirir slot (bandera activa < 5 min).
     */
    private function hayCapturistaEsperando(): bool
    {
        $dir = $this->directorio();
        $ahora = time();
        foreach (glob($dir . DIRECTORY_SEPARATOR . 'priority_wait_*.flag') ?: [] as $flag) {
            if (!is_file($flag)) {
                continue;
            }
            if (($ahora - (int) @filemtime($flag)) > 300) {
                @unlink($flag);
                continue;
            }
            return true;
        }
        return false;
    }

    /**
     * Emite un evento en tiempo real vía Laravel Reverb para actualizar el panel de Caché SSD sin recargas.
     * Nunca interrumpe la descarga/operación si Reverb no está disponible.
     */
    private function emitirEventoCache(string $accion, array $extra = []): void
    {
        try {
            $stats = $this->estadisticas();
            $stats['porcentaje'] = $stats['max_mb'] > 0
                ? min(100, round(($stats['total_mb'] / $stats['max_mb']) * 100, 1))
                : 0;

            broadcast(new PdfCacheActualizadoEvent($accion, array_merge([
                'stats'    => $stats,
                'semaforo' => $this->estadoSemaforo(),
            ], $extra)));
        } catch (\Throwable $e) {
            // No interrumpir el flujo de caché si WebSockets no responde
        }
    }

    /**
     * Libera un slot global de descarga previamente adquirido.
     *
     * @param resource|null $fp
     */
    private function liberarSlotDescarga($fp): void
    {
        if (is_resource($fp)) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    /**
     * Indica si un PDF está marcado con para_trabajar = 0 (y no trabajado) en el índice local,
     * por lo que nunca debe descargarse ni guardarse en el caché SSD.
     */
    public function esExcluidoDeCache(int $indiceId): bool
    {
        if ($indiceId <= 0) {
            return false;
        }

        try {
            $indiceLocal = app(IndicePdfLocalService::class);
            if (!$indiceLocal->estaActivo() || !$indiceLocal->tieneColumnaParaTrabajar()) {
                return false;
            }

            return \App\Models\IndiceArchivoPdf::where('id', $indiceId)
                ->where('para_trabajar', 0)
                ->where('trabajado', 0)
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Garantiza que el PDF exista en el caché local SSD usando bloqueo por archivo,
     * deduplicación exacta por SHA-256 (hard-link 0 ms), semáforo global y descarga atómica.
     *
     * @return array{ok:bool,path:?string,cached:bool,status:int,error:?string,bytes:int}
     */
    public function asegurarEnCache(
        int $indiceId,
        ?int $timeoutSeconds = null,
        bool $prioridadAlta = true,
        ?string $hashEsperado = null
    ): array {
        if ($indiceId <= 0) {
            return ['ok' => false, 'path' => null, 'cached' => false, 'status' => 404, 'error' => 'ID inválido', 'bytes' => 0];
        }

        if ($this->esExcluidoDeCache($indiceId)) {
            return [
                'ok'     => false,
                'path'   => null,
                'cached' => false,
                'status' => 422,
                'error'  => 'PDF excluido (para_trabajar = 0); no se cachea.',
                'bytes'  => 0,
            ];
        }

        $timeout = ($timeoutSeconds !== null && $timeoutSeconds > 0)
            ? $timeoutSeconds
            : max(30, (int) config('services.stellum_bridge.pdf_download_timeout', 240));

        $finalPath = $this->rutaArchivo($indiceId);
        if ($this->existeEnCache($indiceId)) {
            @touch($finalPath);

            return [
                'ok'     => true,
                'path'   => $finalPath,
                'cached' => true,
                'status' => 200,
                'error'  => null,
                'bytes'  => (int) @filesize($finalPath),
            ];
        }

        // Deduplicación instantánea por SHA-256 (0 bytes de red, 0 MB extra de disco)
        $vinculado = $this->vincularDesdeHash($indiceId, $hashEsperado);
        if ($vinculado !== null) {
            return [
                'ok'     => true,
                'path'   => $vinculado,
                'cached' => true,
                'status' => 200,
                'error'  => null,
                'bytes'  => (int) @filesize($vinculado),
            ];
        }

        $lockPath = $this->directorio() . DIRECTORY_SEPARATOR . $indiceId . '.lock';
        $lockFp = @fopen($lockPath, 'c+');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        $slotFp = null;

        try {
            // Doble verificación tras adquirir lock por ID (otro worker pudo haberlo descargado o vinculado recién)
            if ($this->existeEnCache($indiceId)) {
                @touch($finalPath);

                return [
                    'ok'     => true,
                    'path'   => $finalPath,
                    'cached' => true,
                    'status' => 200,
                    'error'  => null,
                    'bytes'  => (int) @filesize($finalPath),
                ];
            }

            $vinculadoLock = $this->vincularDesdeHash($indiceId, $hashEsperado);
            if ($vinculadoLock !== null) {
                return [
                    'ok'     => true,
                    'path'   => $vinculadoLock,
                    'cached' => true,
                    'status' => 200,
                    'error'  => null,
                    'bytes'  => (int) @filesize($vinculadoLock),
                ];
            }

            // Adquirir un slot global del semáforo de descargas concurrentes hacia Stellum
            $slotFp = $this->adquirirSlotDescarga(min(180, $timeout), $prioridadAlta);
            if ($slotFp === null) {
                Log::warning('PdfCacheService: semáforo de descargas lleno tras espera máxima', [
                    'indice_pdf_id' => $indiceId,
                    'max_slots'     => (int) config('services.stellum_bridge.pdf_cache_max_concurrent', 1),
                ]);

                return [
                    'ok'     => false,
                    'path'   => null,
                    'cached' => false,
                    'status' => 504,
                    'error'  => 'Cola de descargas hacia Stellum saturada; intente nuevamente.',
                    'bytes'  => 0,
                ];
            }

            // Triple verificación tras obtener el slot global (incluyendo deduplicación por hash)
            if ($this->existeEnCache($indiceId)) {
                @touch($finalPath);

                return [
                    'ok'     => true,
                    'path'   => $finalPath,
                    'cached' => true,
                    'status' => 200,
                    'error'  => null,
                    'bytes'  => (int) @filesize($finalPath),
                ];
            }

            $vinculadoSlot = $this->vincularDesdeHash($indiceId, $hashEsperado);
            if ($vinculadoSlot !== null) {
                return [
                    'ok'     => true,
                    'path'   => $vinculadoSlot,
                    'cached' => true,
                    'status' => 200,
                    'error'  => null,
                    'bytes'  => (int) @filesize($vinculadoSlot),
                ];
            }

            $tmpPath = $this->directorio() . DIRECTORY_SEPARATOR . $indiceId . '.' . getmypid() . '.tmp';
            @unlink($tmpPath);

            $inicioDescarga = microtime(true);

            $this->emitirEventoCache('descargando', [
                'id' => $indiceId,
            ]);

            $desc = $this->bridge->descargarPdfAArchivo(
                $indiceId,
                $tmpPath,
                $timeout,
                function (array $progreso) use ($indiceId): void {
                    $this->emitirEventoCache('progreso', array_merge([
                        'id' => $indiceId,
                    ], $progreso));
                }
            );

            if (!$desc['ok'] || !is_file($tmpPath)) {
                @unlink($tmpPath);
                $this->liberarSlotDescarga($slotFp);
                $slotFp = null;

                $this->emitirEventoCache('error', [
                    'id'    => $indiceId,
                    'error' => $desc['error'] ?? 'No se pudo descargar el PDF desde Stellum',
                ]);

                return [
                    'ok'     => false,
                    'path'   => null,
                    'cached' => false,
                    'status' => (int) ($desc['status'] ?? 502),
                    'error'  => $desc['error'] ?? 'No se pudo descargar el PDF desde Stellum',
                    'bytes'  => 0,
                ];
            }

            $size = (int) @filesize($tmpPath);
            $header = '';
            $fh = @fopen($tmpPath, 'rb');
            if ($fh) {
                $header = (string) fread($fh, 5);
                fclose($fh);
            }

            if ($size < 100 || !str_starts_with($header, '%PDF')) {
                @unlink($tmpPath);
                Log::warning('PdfCacheService: respuesta de Stellum no es un PDF válido', [
                    'indice_pdf_id' => $indiceId,
                    'bytes'         => $size,
                ]);
                $this->liberarSlotDescarga($slotFp);
                $slotFp = null;

                $this->emitirEventoCache('error', [
                    'id'    => $indiceId,
                    'error' => 'Archivo devuelto por Stellum no es un PDF válido',
                ]);

                return [
                    'ok'     => false,
                    'path'   => null,
                    'cached' => false,
                    'status' => 502,
                    'error'  => 'Archivo devuelto por Stellum no es un PDF válido',
                    'bytes'  => 0,
                ];
            }

            if (!@rename($tmpPath, $finalPath)) {
                @copy($tmpPath, $finalPath);
                @unlink($tmpPath);
            }
            @chmod($finalPath, 0664);

            // Registrar en by_hash/{sha256}.pdf y propagar hard-links a hermanos en sesión con el mismo hash
            $this->registrarPorHash($indiceId, $finalPath, $hashEsperado);
            $this->marcarEstadoCacheado($indiceId, true);

            $this->liberarSlotDescarga($slotFp);
            $slotFp = null;

            $duracionSeg = max(0.05, microtime(true) - $inicioDescarga);
            $velPromKbps = round(($size / $duracionSeg) / 1024, 1);
            $velPromMbps = round((($size * 8) / $duracionSeg) / 1000000, 2);

            $this->emitirEventoCache('descargado', [
                'id'             => $indiceId,
                'bytes'          => $size,
                'mb'             => round($size / 1048576, 2),
                'duracion_seg'   => round($duracionSeg, 2),
                'velocidad_kbps' => $velPromKbps,
                'velocidad_mbps' => $velPromMbps,
                'mtime'          => date('Y-m-d H:i:s', (int) @filemtime($finalPath)),
            ]);

            return [
                'ok'     => true,
                'path'   => $finalPath,
                'cached' => false,
                'status' => 200,
                'error'  => null,
                'bytes'  => $size,
            ];
        } finally {
            $this->liberarSlotDescarga($slotFp);
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
            @unlink($lockPath);
        }
    }

    public function eliminarDeCache(int $indiceId): void
    {
        $existed = is_file($this->rutaArchivo($indiceId));
        @unlink($this->rutaArchivo($indiceId));
        @unlink($this->directorio() . DIRECTORY_SEPARATOR . $indiceId . '.lock');
        $this->marcarEstadoCacheado($indiceId, false);
        if ($existed) {
            $this->emitirEventoCache('eliminado', ['id' => $indiceId]);
        }
    }

    /**
     * Marca en indice_archivos_pdfs.cacheado (1 o 0) si la columna existe.
     */
    public function marcarEstadoCacheado(array|int $ids, bool $cacheado): void
    {
        $lista = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : [$ids])));
        if (empty($lista)) {
            return;
        }
        try {
            if (Schema::hasTable('indice_archivos_pdfs') && Schema::hasColumn('indice_archivos_pdfs', 'cacheado')) {
                $q = \App\Models\IndiceArchivoPdf::whereIn('id', $lista);
                if ($cacheado && Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar')) {
                    $q->where('para_trabajar', 1);
                }
                $q->update(['cacheado' => $cacheado ? 1 : 0]);
            }
        } catch (\Throwable $e) {
            // No interrumpir flujo de caché si la tabla aún no fue migrada
        }
    }

    /**
     * Escanea la carpeta física del caché SSD (*.pdf válidos > 100 bytes) y sincroniza
     * la columna indice_archivos_pdfs.cacheado (1 para los que están en disco, 0 para los demás).
     *
     * @return array{en_disco:int,marcados:int}
     */
    public function sincronizarCacheadosEnBd(): array
    {
        if (!Schema::hasTable('indice_archivos_pdfs') || !Schema::hasColumn('indice_archivos_pdfs', 'cacheado')) {
            return ['en_disco' => 0, 'marcados' => 0];
        }

        $tieneParaTrabajar = Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar');
        if ($tieneParaTrabajar) {
            \App\Models\IndiceArchivoPdf::where('para_trabajar', 0)
                ->where('cacheado', 1)
                ->update(['cacheado' => 0]);
        }

        $dir = $this->directorio();
        $idsEnDisco = [];

        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $file) {
            if (!is_file($file)) {
                continue;
            }
            $id = (int) basename($file, '.pdf');
            if ($id > 0 && (int) @filesize($file) > 100) {
                $idsEnDisco[$id] = true;
            }
        }

        $listaIds = array_keys($idsEnDisco);

        // Reiniciar los que estaban marcados en 1 y ya no existen en disco
        if (empty($listaIds)) {
            \App\Models\IndiceArchivoPdf::where('cacheado', 1)->update(['cacheado' => 0]);
            return ['en_disco' => 0, 'marcados' => 0];
        }

        $marcadosPrevios = \App\Models\IndiceArchivoPdf::where('cacheado', 1)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $quitar = array_values(array_diff($marcadosPrevios, $listaIds));
        foreach (array_chunk($quitar, 500) as $chunkQuitar) {
            \App\Models\IndiceArchivoPdf::whereIn('id', $chunkQuitar)->update(['cacheado' => 0]);
        }

        $marcados = 0;
        foreach (array_chunk($listaIds, 500) as $chunkPoner) {
            $marcados += \App\Models\IndiceArchivoPdf::whereIn('id', $chunkPoner)
                ->when($tieneParaTrabajar, fn ($q) => $q->where('para_trabajar', 1))
                ->where('cacheado', 0)
                ->update(['cacheado' => 1]);
        }

        return [
            'en_disco' => count($listaIds),
            'marcados' => $marcados,
        ];
    }

    /**
     * Elimina exclusivamente del caché SSD los PDFs que tienen para_trabajar = 0 en indice_archivos_pdfs
     * (protegiendo sesiones activas en_captura) y asegura que su columna cacheado quede en 0.
     *
     * @return array{en_disco_descartados:int,eliminados:int,omitidos_activos:int,freed_mb:float,cacheado_reset_bd:int}
     */
    public function purgarDescartadosDeCache(bool $dryRun = false): array
    {
        if (!Schema::hasTable('indice_archivos_pdfs') || !Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar')) {
            return [
                'en_disco_descartados' => 0,
                'eliminados'           => 0,
                'omitidos_activos'     => 0,
                'freed_mb'             => 0.0,
                'cacheado_reset_bd'    => 0,
            ];
        }

        $dir = $this->directorio();
        $archivosDisco = [];
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $file) {
            if (!is_file($file)) {
                continue;
            }
            $id = (int) basename($file, '.pdf');
            if ($id > 0) {
                $archivosDisco[$id] = $file;
            }
        }

        $enCapturaIds = [];
        if (Schema::hasTable('archivos_sesiones')) {
            $enCapturaIds = ArchivoSesion::where('estado', 'en_captura')
                ->whereNotNull('indice_pdf_id')
                ->pluck('indice_pdf_id')
                ->map(fn ($v) => (int) $v)
                ->flip()
                ->all();
        }

        $descartadosEnDisco = [];
        if (!empty($archivosDisco)) {
            foreach (array_chunk(array_keys($archivosDisco), 1000) as $chunkIds) {
                $idsCero = \App\Models\IndiceArchivoPdf::whereIn('id', $chunkIds)
                    ->where('para_trabajar', 0)
                    ->pluck('id')
                    ->map(fn ($v) => (int) $v)
                    ->all();
                foreach ($idsCero as $idCero) {
                    $descartadosEnDisco[] = $idCero;
                }
            }
        }

        $eliminados = 0;
        $omitidosActivos = 0;
        $freedBytes = 0;

        foreach ($descartadosEnDisco as $idDescartado) {
            if (isset($enCapturaIds[$idDescartado])) {
                $omitidosActivos++;
                continue;
            }

            $file = $archivosDisco[$idDescartado] ?? null;
            if (!$file || !is_file($file)) {
                continue;
            }

            $size = (int) @filesize($file);
            if ($dryRun) {
                $eliminados++;
                $freedBytes += $size;
                continue;
            }

            if (@unlink($file)) {
                @unlink($dir . DIRECTORY_SEPARATOR . $idDescartado . '.lock');
                $eliminados++;
                $freedBytes += $size;
            }
        }

        // Limpiar hard-links huérfanos en by_hash/ (nlink <= 1) si se eliminó al menos un archivo
        if (!$dryRun && $eliminados > 0) {
            $hashDir = $dir . DIRECTORY_SEPARATOR . 'by_hash';
            if (is_dir($hashDir)) {
                foreach (glob($hashDir . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $hFile) {
                    if (!is_file($hFile)) {
                        continue;
                    }
                    $st = @stat($hFile);
                    $nlink = $st ? (int) ($st['nlink'] ?? 1) : 1;
                    if ($nlink <= 1) {
                        @unlink($hFile);
                    }
                }
            }
        }

        $cacheadoResetBd = 0;
        if (Schema::hasColumn('indice_archivos_pdfs', 'cacheado')) {
            if ($dryRun) {
                $cacheadoResetBd = \App\Models\IndiceArchivoPdf::where('para_trabajar', 0)
                    ->where('cacheado', 1)
                    ->count();
            } else {
                $cacheadoResetBd = \App\Models\IndiceArchivoPdf::where('para_trabajar', 0)
                    ->where('cacheado', 1)
                    ->update(['cacheado' => 0]);
            }
        }

        if (!$dryRun && $eliminados > 0) {
            $this->emitirEventoCache('purgado', [
                'deleted'  => $eliminados,
                'freed_mb' => round($freedBytes / 1048576, 2),
            ]);
        }

        return [
            'en_disco_descartados' => count($descartadosEnDisco),
            'eliminados'           => $eliminados,
            'omitidos_activos'     => $omitidosActivos,
            'freed_mb'             => round($freedBytes / 1048576, 2),
            'cacheado_reset_bd'    => $cacheadoResetBd,
        ];
    }

    /**
     * Limpia archivos temporales huérfanos, PDFs completados/expirados y garantiza no exceder PDF_CACHE_MAX_MB.
     *
     * @return array{deleted:int,freed_mb:float,remaining_files:int,remaining_mb:float}
     */
    public function purgarExcedentes(): array
    {
        $dir = $this->directorio();
        $maxBytes = max(256, (int) config('services.stellum_bridge.pdf_cache_max_mb', 20480)) * 1024 * 1024;
        $ttlSec = max(1, (int) config('services.stellum_bridge.pdf_cache_ttl_h', 12)) * 3600;
        $completedTtlSec = max(60, (int) config('services.stellum_bridge.pdf_cache_completed_ttl_min', 10) * 60);
        $ahora = time();

        $deleted = 0;
        $freedBytes = 0;

        // 1. Limpiar .tmp, .part*, .flag y .lock huérfanos mayores a 20 min (sin tocar los slots globales del semáforo)
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.{tmp,lock,flag,part*}', GLOB_BRACE) ?: [] as $orphan) {
            if (str_starts_with(basename($orphan), 'download_slot_')) {
                continue;
            }
            if (is_file($orphan) && ($ahora - (int) @filemtime($orphan)) > 1200) {
                @unlink($orphan);
            }
        }

        $enCapturaIds = [];
        $completadosIds = [];
        if (Schema::hasTable('archivos_sesiones')) {
            $enCapturaIds = ArchivoSesion::where('estado', 'en_captura')
                ->whereNotNull('indice_pdf_id')
                ->pluck('indice_pdf_id')
                ->map(fn ($v) => (int) $v)
                ->flip()
                ->all();

            $completadosIds = ArchivoSesion::where('estado', 'completado')
                ->whereNotNull('indice_pdf_id')
                ->pluck('indice_pdf_id')
                ->map(fn ($v) => (int) $v)
                ->flip()
                ->all();
        }

        // Si el índice local está activo, proteger asignado_a y marcar trabajado=1 / para_trabajar=0 para purga
        $descartadosIds = [];
        $indiceLocal = app(IndicePdfLocalService::class);
        if ($indiceLocal->estaActivo()) {
            $asignadosLocal = \App\Models\IndiceArchivoPdf::where('trabajado', 0)
                ->whereNotNull('asignado_a')
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();
            foreach ($asignadosLocal as $aid) {
                $enCapturaIds[$aid] = true;
            }

            $idsEnDisco = [];
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $fTmp) {
                $fid = (int) basename($fTmp, '.pdf');
                if ($fid > 0) {
                    $idsEnDisco[] = $fid;
                }
            }
            if (!empty($idsEnDisco)) {
                $trabajadosDisco = \App\Models\IndiceArchivoPdf::whereIn('id', $idsEnDisco)
                    ->where('trabajado', 1)
                    ->pluck('id')
                    ->map(fn ($v) => (int) $v)
                    ->all();
                foreach ($trabajadosDisco as $tid) {
                    $completadosIds[$tid] = true;
                }

                if ($indiceLocal->tieneColumnaParaTrabajar()) {
                    $descartadosDisco = \App\Models\IndiceArchivoPdf::whereIn('id', $idsEnDisco)
                        ->where('para_trabajar', 0)
                        ->pluck('id')
                        ->map(fn ($v) => (int) $v)
                        ->all();
                    foreach ($descartadosDisco as $did) {
                        $descartadosIds[$did] = true;
                    }
                }
            }
        }

        $archivos = [];
        $totalBytes = 0;

        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $file) {
            if (!is_file($file)) {
                continue;
            }
            $id = (int) basename($file, '.pdf');
            $size = (int) @filesize($file);
            $mtime = (int) @filemtime($file);
            $edad = $ahora - $mtime;

            // Nunca borrar un PDF actualmente en_captura
            if (isset($enCapturaIds[$id])) {
                $totalBytes += $size;
                continue;
            }

            // Borrar descartados (para_trabajar=0), completados tras PDF_CACHE_COMPLETED_TTL_MIN (default 10 min) o expirados por TTL
            if (isset($descartadosIds[$id]) || (isset($completadosIds[$id]) && $edad > $completedTtlSec) || $edad > $ttlSec) {
                if (@unlink($file)) {
                    $deleted++;
                    $freedBytes += $size;
                    $this->marcarEstadoCacheado($id, false);
                    continue;
                }
            }

            $totalBytes += $size;
            $archivos[] = ['id' => $id, 'path' => $file, 'size' => $size, 'mtime' => $mtime];
        }

        // 2. Si supera el límite máximo, purgar los más antiguos (LRU) hasta bajar al 85%
        if ($totalBytes > $maxBytes) {
            usort($archivos, fn ($a, $b) => $a['mtime'] <=> $b['mtime']);
            $targetBytes = (int) ($maxBytes * 0.85);

            foreach ($archivos as $item) {
                if ($totalBytes <= $targetBytes) {
                    break;
                }
                if (@unlink($item['path'])) {
                    $deleted++;
                    $freedBytes += $item['size'];
                    $totalBytes -= $item['size'];
                    $this->marcarEstadoCacheado((int) $item['id'], false);
                }
            }
        }

        $remainingFiles = count(glob($dir . DIRECTORY_SEPARATOR . '*.pdf') ?: []);

        // 3. Limpiar archivos en by_hash/*.pdf huérfanos (sin ningún {id}.pdf enlazado y mayores a 5 min)
        $hashDir = $dir . DIRECTORY_SEPARATOR . 'by_hash';
        if (is_dir($hashDir)) {
            foreach (glob($hashDir . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $hFile) {
                if (!is_file($hFile)) {
                    continue;
                }
                $st = @stat($hFile);
                $nlink = $st ? (int) ($st['nlink'] ?? 1) : 1;
                $edadH = $ahora - (int) @filemtime($hFile);
                if ($nlink <= 1 && $edadH > 300) {
                    $szH = (int) @filesize($hFile);
                    if (@unlink($hFile)) {
                        $freedBytes += $szH;
                    }
                }
            }
        }

        $resPurga = [
            'deleted'         => $deleted,
            'freed_mb'        => round($freedBytes / 1048576, 2),
            'remaining_files' => $remainingFiles,
            'remaining_mb'    => round(max(0, $totalBytes) / 1048576, 2),
        ];

        if ($deleted > 0) {
            $this->emitirEventoCache('purgado', $resPurga);
        }

        return $resPurga;
    }

    public function estadisticas(): array
    {
        $dir = $this->directorio();
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.pdf') ?: [];
        $bytes = 0;
        foreach ($files as $f) {
            $bytes += (int) @filesize($f);
        }

        $freeDiskBytes = @disk_free_space($dir);
        $freeDiskMb = $freeDiskBytes !== false ? round($freeDiskBytes / 1048576, 2) : null;

        return [
            'dir'              => $dir,
            'count'            => count($files),
            'total_mb'         => round($bytes / 1048576, 2),
            'max_mb'           => (int) config('services.stellum_bridge.pdf_cache_max_mb', 20480),
            'free_disk_mb'     => $freeDiskMb,
            'min_free_disk_mb' => (int) config('services.stellum_bridge.pdf_cache_min_free_disk_mb', 15360),
        ];
    }

    /**
     * Evalúa si el caché SSD y el disco raíz tienen espacio suficiente para seguir precargando.
     * Aplica doble candado: cuota máxima de caché (margenPct de max_mb) y mínimo libre físico en disco.
     *
     * @return array{puede:bool,razon:?string,total_mb:float,max_mb:int,limite_precarga_mb:float,free_disk_mb:?float,min_free_disk_mb:int}
     */
    public function tieneEspacioParaPrecarga(float $margenPct = 0.98): array
    {
        $stats = $this->estadisticas();
        $maxMb = max(256, (int) $stats['max_mb']);
        $totalMb = (float) $stats['total_mb'];
        $limitePrecargaMb = round($maxMb * $margenPct, 2);
        $freeDiskMb = $stats['free_disk_mb'];
        $minFreeDiskMb = max(2048, (int) $stats['min_free_disk_mb']);

        if ($totalMb >= $limitePrecargaMb) {
            return [
                'puede'              => false,
                'razon'              => "cuota_llena ({$totalMb} MB / {$maxMb} MB)",
                'total_mb'           => $totalMb,
                'max_mb'             => $maxMb,
                'limite_precarga_mb' => $limitePrecargaMb,
                'free_disk_mb'       => $freeDiskMb,
                'min_free_disk_mb'   => $minFreeDiskMb,
            ];
        }

        if ($freeDiskMb !== null && $freeDiskMb < $minFreeDiskMb) {
            return [
                'puede'              => false,
                'razon'              => "disco_bajo ({$freeDiskMb} MB libres < {$minFreeDiskMb} MB mínimos)",
                'total_mb'           => $totalMb,
                'max_mb'             => $maxMb,
                'limite_precarga_mb' => $limitePrecargaMb,
                'free_disk_mb'       => $freeDiskMb,
                'min_free_disk_mb'   => $minFreeDiskMb,
            ];
        }

        return [
            'puede'              => true,
            'razon'              => null,
            'total_mb'           => $totalMb,
            'max_mb'             => $maxMb,
            'limite_precarga_mb' => $limitePrecargaMb,
            'free_disk_mb'       => $freeDiskMb,
            'min_free_disk_mb'   => $minFreeDiskMb,
        ];
    }

    /**
     * Obtiene directamente los siguientes $lote PDFs pendientes que aún NO están en caché SSD (cacheado = 0),
     * priorizando primero cualquier archivo en_captura que falte en disco.
     *
     * @return array{ok:bool,error:?string,items:array<int,array<string,mixed>>}
     */
    public function obtenerSiguientesNoCacheados(int $lote = 50, string $tipo = 'sellos'): array
    {
        $lote = max(1, min($lote, 500));
        $candidatos = [];
        $hashesVistos = [];

        // 1. Priorizar activos en_captura que aún falten en disco
        if (Schema::hasTable('archivos_sesiones')) {
            $sesionesActivas = ArchivoSesion::where('estado', 'en_captura')
                ->whereNotNull('indice_pdf_id')
                ->orderBy('id')
                ->get(['indice_pdf_id', 'archivo_nombre', 'hash_pdf', 'paginas']);

            foreach ($sesionesActivas as $s) {
                $sid = (int) $s->indice_pdf_id;
                if ($sid <= 0 || isset($candidatos[$sid]) || $this->existeEnCache($sid) || $this->esExcluidoDeCache($sid)) {
                    continue;
                }
                $h = strtolower(trim((string) ($s->hash_pdf ?? '')));
                if ($h !== '' && isset($hashesVistos[$h])) {
                    continue;
                }
                if ($h !== '') {
                    $hashesVistos[$h] = true;
                }
                $candidatos[$sid] = [
                    'id'         => $sid,
                    'nombre'     => (string) ($s->archivo_nombre ?? ('PDF #' . $sid)),
                    'delegacion' => null,
                    'paginas'    => (int) ($s->paginas ?? 0),
                    'hash'       => $s->hash_pdf,
                    'en_captura' => true,
                ];
                if (count($candidatos) >= $lote) {
                    break;
                }
            }
        }

        // 2. Siguientes pendientes con cacheado = 0 en índice local
        $indiceLocal = app(IndicePdfLocalService::class);
        if ($indiceLocal->estaActivo()) {
            $faltan = max(0, $lote - count($candidatos));
            if ($faltan > 0) {
                $idsYaMap = array_fill_keys(array_keys($candidatos), true);
                $siguientes = $indiceLocal->proximosEnCola($tipo, $faltan, $hashesVistos, $idsYaMap, true);
                foreach ($siguientes as $lid => $lmeta) {
                    if (!$this->existeEnCache((int) $lid)) {
                        $candidatos[$lid] = $lmeta;
                    }
                }
            }

            return [
                'ok'    => true,
                'error' => null,
                'items' => array_values($candidatos),
            ];
        }

        // Fallback si el índice local no estuviera activo
        return $this->obtenerProximosCandidatosOrdenados($lote, $tipo);
    }

    /**
     * Consulta los próximos PDFs pendientes usando EXACTAMENTE el mismo criterio operativo que CapturaController::buscarPdf():
     *   1) Primero los PDFs actualmente en_captura (por orden de toma) que aún falten en disco.
     *   2) Luego las mismas fases de buscarPdf():
     *      - Fase 0: q = '01_' (TODO Tuxtla Gutiérrez, todas las entregas, clave requerida '01')
     *      - Fase 1: delegacion = 'Tuxtla Gutiérrez' (clave requerida '01')
     *      - Fase 2: resto de delegaciones (solo cuando ya no queda nada libre en Tuxtla)
     *      con orden = 'reciente_sin_datos_al_final', limit = 250, hasta 200 páginas (50,000 filas),
     *      descartando en bloque completados/pospuestos/auditoria_sellos por ID y por hash,
     *      y omitiendo boletas con 'N-' (que buscarPdf envía automáticamente a inconsistencias).
     *   3) Guarda un puntero ligero de página por fase en caché (10 min) para arrancar directo
     *      donde empiezan los pendientes reales sin re-escanear miles de registros ya completados.
     *
     * @return array{ok:bool,error:?string,items:array<int,array<string,mixed>>}
     */
    public function obtenerProximosCandidatosOrdenados(int $limite = 60, string $tipo = 'sellos'): array
    {
        $limite = max(1, min($limite, 500));
        $enCapturaMap = [];

        if (Schema::hasTable('archivos_sesiones')) {
            $sesionesActivas = ArchivoSesion::where('estado', 'en_captura')
                ->whereNotNull('indice_pdf_id')
                ->orderBy('id')
                ->get(['indice_pdf_id', 'archivo_nombre', 'hash_pdf', 'paginas']);

            foreach ($sesionesActivas as $s) {
                $sid = (int) $s->indice_pdf_id;
                if ($sid > 0 && !isset($enCapturaMap[$sid])) {
                    $enCapturaMap[$sid] = [
                        'id'         => $sid,
                        'nombre'     => (string) ($s->archivo_nombre ?? ('PDF #' . $sid)),
                        'delegacion' => null,
                        'paginas'    => (int) ($s->paginas ?? 0),
                        'hash'       => $s->hash_pdf,
                        'en_captura' => true,
                    ];
                }
            }
        }

        $candidatos = [];
        $hashesVistos = [];

        // 1. Priorizar activos en_captura (deduplicados por hash para no descargar 2 veces el mismo archivo)
        foreach ($enCapturaMap as $sid => $meta) {
            if ($this->esExcluidoDeCache((int) $sid)) {
                continue;
            }
            $h = strtolower(trim((string) ($meta['hash'] ?? '')));
            if ($h !== '' && isset($hashesVistos[$h])) {
                continue;
            }
            if ($h !== '') {
                $hashesVistos[$h] = true;
            }
            $candidatos[$sid] = $meta;
            if (count($candidatos) >= $limite) {
                break;
            }
        }

        // 2. MODO ÍNDICE LOCAL: consumir EXACTAMENTE la misma cola ordenada que CapturaController::buscarPdf()
        $indiceLocal = app(IndicePdfLocalService::class);
        if ($indiceLocal->estaActivo()) {
            $faltanLocal = max(0, $limite - count($candidatos));
            if ($faltanLocal > 0) {
                $idsYaMap = array_fill_keys(array_keys($candidatos), true);
                $siguientesLocal = $indiceLocal->proximosEnCola($tipo, $faltanLocal, $hashesVistos, $idsYaMap);
                foreach ($siguientesLocal as $lid => $lmeta) {
                    $candidatos[$lid] = $lmeta;
                }
            }

            $resultado = [];
            $pos = 1;
            foreach ($candidatos as $id => $meta) {
                $path = $this->rutaArchivo($id);
                $enCache = is_file($path) && (int) @filesize($path) > 100;
                $bytes = $enCache ? (int) @filesize($path) : 0;
                $mtime = $enCache ? (int) @filemtime($path) : null;
                $posicionActual = $pos++;
                $resultado[] = [
                    'posicion'   => $posicionActual,
                    'pos'        => $posicionActual,
                    'id'         => (int) $id,
                    'nombre'     => $meta['nombre'],
                    'delegacion' => $meta['delegacion'],
                    'paginas'    => (int) $meta['paginas'],
                    'hash'       => $meta['hash'],
                    'en_captura' => (bool) $meta['en_captura'],
                    'en_cache'   => $enCache,
                    'mb'         => $enCache ? round($bytes / 1048576, 2) : 0.0,
                    'bytes'      => $bytes,
                    'mtime'      => $mtime ? date('Y-m-d H:i:s', $mtime) : null,
                ];
            }

            return [
                'ok'    => true,
                'error' => null,
                'items' => $resultado,
            ];
        }

        // 2. Mismas fases exactas que CapturaController::buscarPdf() (modo fallback Stellum)
        $fases = [
            ['delegacion' => null,               'q' => '01_', 'clave_requerida' => '01'],
            ['delegacion' => 'Tuxtla Gutiérrez', 'q' => null,  'clave_requerida' => '01'],
            ['delegacion' => null,               'q' => null,  'clave_requerida' => null],
        ];

        // Si existen delegaciones explícitamente asignadas activas en asignaciones_captura_usuarios, incluirlas también
        if (Schema::hasTable('asignaciones_captura_usuarios') && Schema::hasTable('delegaciones')) {
            $delIdsAsig = \Illuminate\Support\Facades\DB::table('asignaciones_captura_usuarios')
                ->where('activo', true)
                ->whereNotNull('delegacion_id')
                ->distinct()
                ->pluck('delegacion_id');

            foreach ($delIdsAsig as $dId) {
                $delObj = \Illuminate\Support\Facades\DB::table('delegaciones')->where('id', $dId)->first(['id', 'clave', 'nombre']);
                if ($delObj) {
                    $claveDel = str_pad((string) ($delObj->clave ?? $delObj->id), 2, '0', STR_PAD_LEFT);
                    if ($claveDel !== '01') {
                        array_splice($fases, 2, 0, [[
                            'delegacion'      => null,
                            'q'               => $claveDel . '_',
                            'clave_requerida' => $claveDel,
                        ]]);
                    }
                }
            }
        }

        $tablaAud = match ($tipo) {
            'sellos'   => 'auditoria_sellos',
            'notarias' => 'auditoria_notarias',
            'catastro' => 'auditoria_catastro',
            default    => 'auditoria_registros',
        };
        $tieneSesiones = Schema::hasTable('archivos_sesiones');
        $tieneAuditoria = Schema::hasTable($tablaAud);

        $ultimoError = null;
        $algunoOk = false;
        $maxPaginasFase = 200; // Igual que CapturaController::buscarPdf() (200 * 250 = 50,000 filas)

        foreach ($fases as $idxFase => $fase) {
            if (count($candidatos) >= $limite) {
                break;
            }

            $cursorKey = 'pdf_prefetch_page_cursor_v2_' . md5($tipo . '|' . ($fase['q'] ?? '') . '|' . ($fase['delegacion'] ?? ''));
            $paginaInicio = max(0, ((int) \Illuminate\Support\Facades\Cache::get($cursorKey, 0)) - 1);
            $primeraPaginaConPendiente = null;

            for ($page = $paginaInicio; $page < $maxPaginasFase && count($candidatos) < $limite; $page++) {
                $params = [
                    'tipo'          => $tipo,
                    'clasificacion' => 'entregable',
                    'orden'         => 'reciente_sin_datos_al_final',
                    'page'          => $page,
                    'limit'         => 250,
                ];
                if (!empty($fase['delegacion'])) {
                    $params['delegacion'] = $fase['delegacion'];
                }
                if (!empty($fase['q'])) {
                    $params['q'] = $fase['q'];
                }

                $resp = $this->bridge->listarIndice($params);
                if (empty($resp['ok'])) {
                    $ultimoError = $resp['error'] ?? 'Stellum no respondió al índice';
                    break;
                }
                $algunoOk = true;

                $items = $resp['items'] ?? [];
                if (empty($items)) {
                    break;
                }

                // Mismo ordenamiento de respaldo en PHP que CapturaController::buscarPdf()
                usort($items, static function (array $a, array $b): int {
                    $nomA = (string) ($a['nombre'] ?? '');
                    $nomB = (string) ($b['nombre'] ?? '');
                    $sinA = isset($a['sin_datos_nombre'])
                        ? (int) $a['sin_datos_nombre']
                        : (preg_match('/^\d{2}_(?:0+_){4,6}\d{4}_/', $nomA) ? 1 : 0);
                    $sinB = isset($b['sin_datos_nombre'])
                        ? (int) $b['sin_datos_nombre']
                        : (preg_match('/^\d{2}_(?:0+_){4,6}\d{4}_/', $nomB) ? 1 : 0);
                    if ($sinA !== $sinB) {
                        return $sinA <=> $sinB;
                    }
                    $anioA = isset($a['anio_nombre'])
                        ? (int) $a['anio_nombre']
                        : (preg_match('/_((?:18|19|20)\d{2})_[^_]+_[^_]+(?:\.pdf)?$/i', $nomA, $mA) ? (int) $mA[1] : 0);
                    $anioB = isset($b['anio_nombre'])
                        ? (int) $b['anio_nombre']
                        : (preg_match('/_((?:18|19|20)\d{2})_[^_]+_[^_]+(?:\.pdf)?$/i', $nomB, $mB) ? (int) $mB[1] : 0);
                    if ($anioA !== $anioB) {
                        return $anioB <=> $anioA;
                    }
                    return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
                });

                // Pre-filtrar en bloque exacto igual que CapturaController::buscarPdf() (O(1) en memoria)
                $batchIds = [];
                $batchHashes = [];
                foreach ($items as $itPre) {
                    if (!empty($itPre['id'])) {
                        $batchIds[] = (int) $itPre['id'];
                    }
                    $hPre = trim((string) ($itPre['hash'] ?? ''));
                    if ($hPre !== '') {
                        $batchHashes[] = $hPre;
                    }
                }

                $idsOcupadosSesion = ($tieneSesiones && !empty($batchIds))
                    ? ArchivoSesion::whereIn('indice_pdf_id', $batchIds)
                        ->whereIn('estado', ['completado', 'pospuesto'])
                        ->pluck('indice_pdf_id')
                        ->flip()
                        ->all()
                    : [];

                $hashesOcupadosSesion = ($tieneSesiones && !empty($batchHashes))
                    ? ArchivoSesion::whereIn('hash_pdf', array_unique($batchHashes))
                        ->whereIn('estado', ['completado', 'pospuesto'])
                        ->pluck('hash_pdf')
                        ->flip()
                        ->all()
                    : [];

                $idsOcupadosAuditoria = ($tieneAuditoria && !empty($batchIds))
                    ? \Illuminate\Support\Facades\DB::table($tablaAud)
                        ->whereIn('indice_pdf_id', $batchIds)
                        ->where('accion', '!=', 'rotar_pagina')
                        ->pluck('indice_pdf_id')
                        ->flip()
                        ->all()
                    : [];

                $hashesOcupadosAuditoria = [];
                if ($tieneAuditoria && !empty($batchHashes)) {
                    $uHashes = array_values(array_unique($batchHashes));
                    $rowsHashAud = \Illuminate\Support\Facades\DB::table($tablaAud)
                        ->where('accion', '!=', 'rotar_pagina')
                        ->where(function ($q) use ($uHashes) {
                            $q->whereIn('hash', $uHashes)
                              ->orWhereIn('hash_anterior', $uHashes)
                              ->orWhereIn('hash_nuevo', $uHashes);
                        })
                        ->get(['hash', 'hash_anterior', 'hash_nuevo']);

                    foreach ($rowsHashAud as $rha) {
                        foreach (['hash', 'hash_anterior', 'hash_nuevo'] as $colH) {
                            $hv = trim((string) ($rha->$colH ?? ''));
                            if ($hv !== '') {
                                $hashesOcupadosAuditoria[$hv] = true;
                            }
                        }
                    }
                }

                $claveReq = $fase['clave_requerida'] ?? null;

                foreach ($items as $item) {
                    $id = isset($item['id']) ? (int) $item['id'] : 0;
                    if ($id <= 0 || isset($candidatos[$id])) {
                        continue;
                    }

                    $hashItem = trim((string) ($item['hash'] ?? ''));

                    if (
                        isset($idsOcupadosSesion[$id]) ||
                        isset($idsOcupadosAuditoria[$id]) ||
                        ($hashItem !== '' && (isset($hashesOcupadosSesion[$hashItem]) || isset($hashesOcupadosAuditoria[$hashItem])))
                    ) {
                        continue;
                    }

                    $nombreRaw = (string) ($item['nombre'] ?? ('PDF #' . $id));
                    $nombreSinExt = preg_replace('/\.pdf$/i', '', $nombreRaw);

                    // Mismo filtro estricto de clave de delegación que CapturaController::buscarPdf()
                    if ($claveReq !== null && !preg_match('/^' . preg_quote($claveReq, '/') . '[_-]/', $nombreSinExt)) {
                        continue;
                    }

                    // Mismo descarte de posibles boletas de inscripción (N-) que buscarPdf() envía a inconsistencias
                    if (preg_match('/(?:^|_)N-/i', $nombreSinExt)) {
                        continue;
                    }

                    if ($primeraPaginaConPendiente === null) {
                        $primeraPaginaConPendiente = $page;
                    }

                    $hKey = strtolower($hashItem);
                    if ($hKey !== '' && isset($hashesVistos[$hKey])) {
                        continue;
                    }
                    if ($hKey !== '') {
                        $hashesVistos[$hKey] = true;
                    }

                    $candidatos[$id] = [
                        'id'         => $id,
                        'nombre'     => $nombreRaw,
                        'delegacion' => $item['delegacion'] ?? null,
                        'paginas'    => (int) ($item['paginas'] ?? 0),
                        'hash'       => $hashItem !== '' ? $hashItem : null,
                        'en_captura' => isset($enCapturaMap[$id]),
                    ];

                    if (count($candidatos) >= $limite) {
                        break;
                    }
                }

                if (empty($resp['has_more']) && count($items) < 250) {
                    break;
                }
            }

            if ($primeraPaginaConPendiente !== null) {
                \Illuminate\Support\Facades\Cache::put($cursorKey, $primeraPaginaConPendiente, 600);
            }
        }

        // Enriquecer cada candidato con su estatus real en disco SSD
        $resultado = [];
        $pos = 1;
        foreach ($candidatos as $id => $meta) {
            $path = $this->rutaArchivo($id);
            $enCache = is_file($path) && (int) @filesize($path) > 100;
            $bytes = $enCache ? (int) @filesize($path) : 0;
            $mtime = $enCache ? (int) @filemtime($path) : null;

            $resultado[] = [
                'posicion'    => $pos++,
                'id'          => $id,
                'nombre'      => $meta['nombre'],
                'delegacion'  => $meta['delegacion'],
                'paginas'     => $meta['paginas'],
                'hash'        => $meta['hash'],
                'en_captura'  => (bool) $meta['en_captura'],
                'en_cache'    => $enCache,
                'bytes'       => $bytes,
                'mb'          => round($bytes / 1048576, 2),
                'mtime'       => $mtime ? date('Y-m-d H:i:s', $mtime) : null,
            ];
        }

        return [
            'ok'    => $algunoOk || !empty($resultado),
            'error' => (!$algunoOk && empty($resultado)) ? $ultimoError : null,
            'items' => $resultado,
        ];
    }

    /**
     * Inspecciona el estado en tiempo real de los slots del semáforo global de descargas.
     *
     * @return array{max_slots:int,ocupados:int,libres:int}
     */
    public function estadoSemaforo(): array
    {
        $maxSlots = max(1, (int) config('services.stellum_bridge.pdf_cache_max_concurrent', 1));
        $dir = $this->directorio();
        $ocupados = 0;

        for ($slot = 0; $slot < $maxSlots; $slot++) {
            $slotPath = $dir . DIRECTORY_SEPARATOR . 'download_slot_' . $slot . '.lock';
            if (!is_file($slotPath)) {
                continue;
            }
            $fp = @fopen($slotPath, 'c+');
            if (!$fp) {
                continue;
            }
            if (@flock($fp, LOCK_EX | LOCK_NB)) {
                @flock($fp, LOCK_UN);
            } else {
                $ocupados++;
            }
            @fclose($fp);
        }

        return [
            'max_slots' => $maxSlots,
            'ocupados'  => $ocupados,
            'libres'    => max(0, $maxSlots - $ocupados),
        ];
    }

    /**
     * Lista todos los archivos PDF almacenados actualmente en el directorio de caché SSD.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listarArchivosEnDisco(): array
    {
        $dir = $this->directorio();
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.pdf') ?: [];
        $ahora = time();

        $sesionesMap = [];
        if (Schema::hasTable('archivos_sesiones')) {
            $sesiones = ArchivoSesion::whereNotNull('indice_pdf_id')
                ->orderByDesc('id')
                ->get(['indice_pdf_id', 'archivo_nombre', 'estado', 'paginas']);
            foreach ($sesiones as $s) {
                $sid = (int) $s->indice_pdf_id;
                if ($sid > 0 && !isset($sesionesMap[$sid])) {
                    $sesionesMap[$sid] = [
                        'nombre'  => $s->archivo_nombre,
                        'estado'  => $s->estado,
                        'paginas' => (int) ($s->paginas ?? 0),
                    ];
                }
            }
        }

        $lista = [];
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $id = (int) basename($file, '.pdf');
            $bytes = (int) @filesize($file);
            $mtime = (int) @filemtime($file);

            $header = '';
            $fh = @fopen($file, 'rb');
            if ($fh) {
                $header = (string) fread($fh, 5);
                fclose($fh);
            }
            $valido = $bytes >= 100 && str_starts_with($header, '%PDF');
            $metaSesion = $sesionesMap[$id] ?? null;

            $lista[] = [
                'id'         => $id,
                'archivo'    => basename($file),
                'nombre'     => $metaSesion['nombre'] ?? null,
                'estado_bd'  => $metaSesion['estado'] ?? 'en_cache',
                'en_captura' => ($metaSesion['estado'] ?? '') === 'en_captura',
                'bytes'      => $bytes,
                'mb'         => round($bytes / 1048576, 2),
                'valido'     => $valido,
                'mtime'      => date('Y-m-d H:i:s', $mtime),
                'mtime_ts'   => $mtime,
                'edad_min'   => max(0, (int) floor(($ahora - $mtime) / 60)),
            ];
        }

        usort($lista, fn ($a, $b) => $b['mtime_ts'] <=> $a['mtime_ts']);

        return $lista;
    }

    /**
     * Elimina todos los PDFs cacheados en disco que NO estén actualmente en_captura,
     * además de archivos .tmp y .lock huérfanos (respetando download_slot_*.lock).
     *
     * @return array{deleted:int,skipped_active:int,freed_mb:float}
     */
    public function limpiarTodosNoActivos(): array
    {
        $dir = $this->directorio();
        $enCapturaIds = [];

        if (Schema::hasTable('archivos_sesiones')) {
            $enCapturaIds = ArchivoSesion::where('estado', 'en_captura')
                ->whereNotNull('indice_pdf_id')
                ->pluck('indice_pdf_id')
                ->map(fn ($v) => (int) $v)
                ->flip()
                ->all();
        }

        $indiceLocal = app(IndicePdfLocalService::class);
        if ($indiceLocal->estaActivo()) {
            $asignadosLocal = \App\Models\IndiceArchivoPdf::where('trabajado', 0)
                ->whereNotNull('asignado_a')
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();
            foreach ($asignadosLocal as $aid) {
                $enCapturaIds[$aid] = true;
            }
        }

        $deleted = 0;
        $skippedActive = 0;
        $freedBytes = 0;

        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $file) {
            if (!is_file($file)) {
                continue;
            }
            $id = (int) basename($file, '.pdf');
            if (isset($enCapturaIds[$id])) {
                $skippedActive++;
                continue;
            }
            $size = (int) @filesize($file);
            if (@unlink($file)) {
                $deleted++;
                $freedBytes += $size;
                $this->marcarEstadoCacheado($id, false);
            }
        }

        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.{tmp,lock,flag,part*}', GLOB_BRACE) ?: [] as $orphan) {
            if (str_starts_with(basename($orphan), 'download_slot_')) {
                continue;
            }
            @unlink($orphan);
        }

        // Eliminar hashes huérfanos en by_hash/ sin referencias activas para liberar espacio real en SSD
        $hashDir = $dir . DIRECTORY_SEPARATOR . 'by_hash';
        if (is_dir($hashDir)) {
            foreach (glob($hashDir . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $hFile) {
                if (!is_file($hFile)) {
                    continue;
                }
                $st = @stat($hFile);
                $nlink = $st ? (int) ($st['nlink'] ?? 1) : 1;
                if ($nlink <= 1) {
                    @unlink($hFile);
                }
            }
        }

        $resLimpieza = [
            'deleted'        => $deleted,
            'skipped_active' => $skippedActive,
            'freed_mb'       => round($freedBytes / 1048576, 2),
        ];

        if ($deleted > 0) {
            $this->emitirEventoCache('limpiado', $resLimpieza);
        }

        return $resLimpieza;
    }
}
