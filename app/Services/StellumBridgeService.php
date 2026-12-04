<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StellumBridgeService
{
    private string $baseUrl;
    private string $token;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.stellum_bridge.url', ''), '/');
        $this->token   = (string) config('services.stellum_bridge.token', '');
    }

    /**
     * Consulta un bloque de registros en indice_archivos_pdfs usando paginación por cursor (millones de filas).
     */
    public function listarIndice(array $filtros = []): array
    {
        if ($this->baseUrl === '' || !preg_match('#^https?://#i', $this->baseUrl)) {
            return ['ok' => false, 'error' => 'STELLUM_BRIDGE_URL no configurada en .env', 'items' => []];
        }

        try {
            $filtros['bridge_token'] = $this->token;
            $response = Http::withToken($this->token)
                ->retry(3, 350, function (\Exception $exception, $request) {
                    if ($exception instanceof \Illuminate\Http\Client\RequestException) {
                        $status = $exception->response?->status() ?? 0;
                        return in_array($status, [429, 500, 502, 503, 504], true);
                    }
                    return $exception instanceof \Illuminate\Http\Client\ConnectionException;
                }, throw: false)
                ->timeout(20)
                ->get($this->baseUrl . '/indice-pdfs', $filtros);

            if ($response->successful()) {
                return $response->json() ?: ['ok' => false, 'items' => []];
            }
            $jsonErr = $response->json();
            $detalle = is_array($jsonErr) && !empty($jsonErr['error']) ? ': ' . $jsonErr['error'] : '';
            return ['ok' => false, 'status' => $response->status(), 'error' => 'HTTP ' . $response->status() . $detalle, 'items' => []];
        } catch (\Throwable $e) {
            Log::warning('StellumBridgeService::listarIndice error: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage(), 'items' => []];
        }
    }

    /**
     * Solicita a Stellum un grupo de 2 o más PDFs entregables que compartan exactamente el mismo hash.
     */
    public function buscarGrupoMismoHash(string $tipo = 'sellos', array $excluirHashes = []): array
    {
        if ($this->baseUrl === '' || !preg_match('#^https?://#i', $this->baseUrl)) {
            return ['ok' => false, 'error' => 'STELLUM_BRIDGE_URL no configurada en .env', 'items' => []];
        }

        try {
            $params = [
                'tipo'         => $tipo,
                'bridge_token' => $this->token,
            ];
            if (!empty($excluirHashes)) {
                $params['excluir_hashes'] = implode(',', array_slice($excluirHashes, 0, 50));
            }
            $response = Http::withToken($this->token)
                ->timeout(35)
                ->get($this->baseUrl . '/indice-pdfs/grupo-hash', $params);

            if ($response->successful()) {
                $data = $response->json() ?: ['ok' => false, 'items' => []];
                if (!empty($data['ok']) && !empty($data['items']) && count($data['items']) >= 2) {
                    return $data;
                }
            }

            // Respaldo automático si el endpoint /grupo-hash aún no está desplegado en Stellum (HTTP 404):
            // escanear bloques de 500 registros mediante /indice-pdfs y agrupar por hash exacto.
            return $this->buscarGrupoMismoHashPorEscaneo($tipo, $excluirHashes);
        } catch (\Throwable $e) {
            Log::warning('StellumBridgeService::buscarGrupoMismoHash error: ' . $e->getMessage());
            return $this->buscarGrupoMismoHashPorEscaneo($tipo, $excluirHashes);
        }
    }

    /**
     * Escanea páginas de /indice-pdfs (limit=500) para encontrar un grupo de 2+ PDFs entregables
     * que compartan exactamente el mismo hash SHA-256 (funciona incluso sin el endpoint /grupo-hash).
     */
    private function buscarGrupoMismoHashPorEscaneo(string $tipo = 'sellos', array $excluirHashes = []): array
    {
        $excluirMap = [];
        foreach ($excluirHashes as $h) {
            $hTrim = strtolower(trim((string) $h));
            if ($hTrim !== '') {
                $excluirMap[$hTrim] = true;
            }
        }

        $gruposPorHash = [];
        $afterId = 0;
        $hashEncontrado = null;

        for ($pagina = 0; $pagina < 12; $pagina++) {
            $res = $this->listarIndice([
                'tipo'          => $tipo,
                'clasificacion' => 'entregable',
                'after_id'      => $afterId,
                'limit'         => 500,
            ]);

            if (empty($res['ok']) || empty($res['items'])) {
                break;
            }

            foreach ($res['items'] as $it) {
                if (strtolower((string) ($it['clasificacion'] ?? '')) !== 'entregable') {
                    continue;
                }
                if ($tipo !== '' && !empty($it['tipo']) && strtolower((string) $it['tipo']) !== strtolower($tipo)) {
                    continue;
                }
                $h = trim((string) ($it['hash'] ?? ''));
                if ($h === '' || isset($excluirMap[strtolower($h)])) {
                    continue;
                }
                $hKey = strtolower($h);
                $gruposPorHash[$hKey][] = $it;
                if (count($gruposPorHash[$hKey]) >= 2 && $hashEncontrado === null) {
                    $hashEncontrado = $hKey;
                }
            }

            if ($hashEncontrado !== null && count($gruposPorHash[$hashEncontrado]) >= 2) {
                $itemsGrupo = $gruposPorHash[$hashEncontrado];
                return [
                    'ok'    => true,
                    'hash'  => $itemsGrupo[0]['hash'] ?? $hashEncontrado,
                    'count' => count($itemsGrupo),
                    'items' => $itemsGrupo,
                ];
            }

            if (empty($res['has_more'])) {
                break;
            }
            $afterId = (int) ($res['last_id'] ?? $afterId);
        }

        return [
            'ok'    => false,
            'error' => 'No se encontraron más grupos de PDFs entregables con el mismo hash.',
            'items' => [],
        ];
    }

    /**
     * Verifica si un nombre de archivo ya existe en los entregables de indice_archivos_pdfs en Stellum.
     */
    public function verificarExistenciaEnEntregables(string $nombreArchivo, ?string $tipo = null, ?int $excluirId = null): array
    {
        if (empty($this->token)) {
            return ['ok' => false, 'existe' => false, 'coincidencia' => null, 'motivo' => 'STELLUM_BRIDGE_TOKEN no configurado'];
        }

        try {
            $response = Http::withToken($this->token)
                ->timeout(10)
                ->post($this->baseUrl . '/indice-pdfs/verificar-existencia', [
                    'nombre'     => $nombreArchivo,
                    'tipo'       => $tipo,
                    'excluir_id' => $excluirId,
                ]);

            if ($response->successful()) {
                return $response->json() ?: ['ok' => false, 'existe' => false, 'coincidencia' => null];
            }
            return ['ok' => false, 'existe' => false, 'coincidencia' => null, 'status' => $response->status()];
        } catch (\Throwable $e) {
            Log::warning('StellumBridgeService::verificarExistencia error: ' . $e->getMessage());
            return ['ok' => false, 'existe' => false, 'coincidencia' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Descarga el contenido binario del PDF desde Stellum para servirlo vía proxy (mismo origen, sin exponer token).
     * Envía el token únicamente por header Authorization: Bearer para evitar filtrarlo en logs de URL.
     */
    public function obtenerStreamPdf(int $indicePdfId)
    {
        return Http::withToken($this->token)
            ->timeout(90)
            ->get($this->baseUrl . '/indice-pdfs/' . $indicePdfId . '/stream');
    }

    /**
     * Descarga un PDF desde Stellum en streaming directo a disco (sin cargar el archivo completo en RAM).
     * Usa timeout amplio + CURLOPT_LOW_SPEED_LIMIT para no cortar descargas activas de PDFs pesados (20+ MB),
     * abortando únicamente si el flujo se congela realmente.
     * Si se proporciona $onProgress, invoca el callback cada ~1s con bytes, total, porcentaje y velocidad real.
     */
    public function descargarPdfAArchivo(
        int $indicePdfId,
        string $destinoPath,
        ?int $timeoutSeconds = null,
        ?callable $onProgress = null
    ): array {
        if ($this->baseUrl === '' || !preg_match('#^https?://#i', $this->baseUrl)) {
            return ['ok' => false, 'status' => 502, 'error' => 'STELLUM_BRIDGE_URL no configurada en .env'];
        }

        $timeout = ($timeoutSeconds !== null && $timeoutSeconds > 0)
            ? $timeoutSeconds
            : max(30, (int) config('services.stellum_bridge.pdf_download_timeout', 240));

        $lowSpeedLimit = max(1024, (int) config('services.stellum_bridge.pdf_low_speed_limit', 10240));
        $lowSpeedTime  = max(15, (int) config('services.stellum_bridge.pdf_low_speed_time', 45));

        $curlOptions = [];
        if (defined('CURLOPT_LOW_SPEED_LIMIT')) {
            $curlOptions[constant('CURLOPT_LOW_SPEED_LIMIT')] = $lowSpeedLimit;
        }
        if (defined('CURLOPT_LOW_SPEED_TIME')) {
            $curlOptions[constant('CURLOPT_LOW_SPEED_TIME')] = $lowSpeedTime;
        }
        if (defined('CURLOPT_TCP_KEEPALIVE')) {
            $curlOptions[constant('CURLOPT_TCP_KEEPALIVE')] = 1;
        }
        if (defined('CURLOPT_TCP_KEEPIDLE')) {
            $curlOptions[constant('CURLOPT_TCP_KEEPIDLE')] = 30;
        }
        if (defined('CURLOPT_TCP_KEEPINTVL')) {
            $curlOptions[constant('CURLOPT_TCP_KEEPINTVL')] = 15;
        }

        $guzzleOptions = !empty($curlOptions) ? ['curl' => $curlOptions] : [];

        if ($onProgress !== null) {
            $inicioTs = microtime(true);
            $ultimoEmitTs = $inicioTs;
            $ultimosBytes = 0;

            $guzzleOptions['progress'] = static function (
                $downloadTotal,
                $downloadedBytes
            ) use ($onProgress, $inicioTs, &$ultimoEmitTs, &$ultimosBytes): void {
                $downloaded = (int) $downloadedBytes;
                $total = (int) $downloadTotal;
                if ($downloaded <= 0) {
                    return;
                }

                $ahora = microtime(true);
                $dt = $ahora - $ultimoEmitTs;
                if ($dt < 1.0 && ($total <= 0 || $downloaded < $total)) {
                    return;
                }

                $deltaBytes = max(0, $downloaded - $ultimosBytes);
                $bpsInst = $dt > 0 ? ($deltaBytes / $dt) : 0;
                $dtTotal = max(0.05, $ahora - $inicioTs);
                $bpsProm = $downloaded / $dtTotal;

                $ultimoEmitTs = $ahora;
                $ultimosBytes = $downloaded;

                $onProgress([
                    'bytes_recibidos'     => $downloaded,
                    'bytes_totales'       => $total,
                    'mb_recibidos'        => round($downloaded / 1048576, 2),
                    'mb_totales'          => $total > 0 ? round($total / 1048576, 2) : null,
                    'porcentaje'          => $total > 0 ? min(100, round(($downloaded / $total) * 100, 1)) : null,
                    'velocidad_kbps'      => round($bpsInst / 1024, 1),
                    'velocidad_mbps'      => round(($bpsInst * 8) / 1000000, 2),
                    'velocidad_prom_kbps' => round($bpsProm / 1024, 1),
                ]);
            };
        }

        $url = $this->baseUrl . '/indice-pdfs/' . $indicePdfId . '/stream';

        // Si el PDF es grande (>= pdf_multipart_min_mb) y Stellum soporta HTTP 206 Range,
        // dividir la descarga en N conexiones paralelas (curl_multi) concentradas en ESTE único PDF
        // para terminar el #1 mucho más rápido aprovechando múltiples flujos TCP.
        $chunks = max(1, min(12, (int) config('services.stellum_bridge.pdf_multipart_chunks', 8)));
        $minBytesMultipart = max(1, (int) config('services.stellum_bridge.pdf_multipart_min_mb', 4)) * 1048576;

        if ($chunks > 1 && function_exists('curl_multi_init') && !app()->runningUnitTests()) {
            $multiRes = $this->descargarPdfMultiparte(
                $indicePdfId,
                $url,
                $destinoPath,
                $chunks,
                $minBytesMultipart,
                $timeout,
                $lowSpeedLimit,
                $lowSpeedTime,
                $onProgress
            );

            if ($multiRes !== null) {
                return $multiRes;
            }
        }

        try {
            $response = Http::withToken($this->token)
                ->connectTimeout(20)
                ->timeout($timeout)
                ->withOptions($guzzleOptions)
                ->sink($destinoPath)
                ->get($url);

            if ($response->successful()) {
                return ['ok' => true, 'status' => $response->status(), 'error' => null];
            }

            return [
                'ok'     => false,
                'status' => $response->status(),
                'error'  => 'HTTP ' . $response->status(),
            ];
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::warning('StellumBridgeService::descargarPdfAArchivo timeout/conexión', [
                'indice_pdf_id' => $indicePdfId,
                'mensaje'       => $e->getMessage(),
            ]);
            return ['ok' => false, 'status' => 504, 'error' => 'Timeout o error de conexión con Stellum'];
        } catch (\Throwable $e) {
            Log::warning('StellumBridgeService::descargarPdfAArchivo error', [
                'indice_pdf_id' => $indicePdfId,
                'mensaje'       => $e->getMessage(),
            ]);
            return ['ok' => false, 'status' => 502, 'error' => $e->getMessage()];
        }
    }

    /**
     * Descarga acelerada en N segmentos paralelos usando HTTP 206 Partial Content (Range) y curl_multi.
     * Devuelve null si el archivo es pequeño (< $minBytes) o el origen no soporta Range (206),
     * para que el llamador continúe con la descarga normal de 1 solo flujo.
     */
    private function descargarPdfMultiparte(
        int $indicePdfId,
        string $url,
        string $destinoPath,
        int $chunks,
        int $minBytes,
        int $timeout,
        int $lowSpeedLimit,
        int $lowSpeedTime,
        ?callable $onProgress = null
    ): ?array {
        // 1. Sonda ligera de 1 byte (Range: bytes=0-0) para verificar HTTP 206 y obtener tamaño exacto
        $probeCh = curl_init($url);
        if (!$probeCh) {
            return null;
        }

        $totalBytes = 0;
        curl_setopt_array($probeCh, [
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->token,
                'Range: bytes=0-0',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$totalBytes): int {
                if (preg_match('#^Content-Range:\s*bytes\s+\d+-\d+/(\d+)#i', trim($headerLine), $m)) {
                    $totalBytes = (int) $m[1];
                }
                return strlen($headerLine);
            },
        ]);

        curl_exec($probeCh);
        $probeStatus = (int) curl_getinfo($probeCh, CURLINFO_HTTP_CODE);
        $probeErrno  = curl_errno($probeCh);
        curl_close($probeCh);

        // Si es 404 real, devolverlo directo sin reintentar
        if ($probeErrno === 0 && $probeStatus === 404) {
            return ['ok' => false, 'status' => 404, 'error' => 'HTTP 404'];
        }

        // Si no soporta 206 o el PDF es pequeño, usar descarga normal de 1 flujo
        if ($probeErrno !== 0 || $probeStatus !== 206 || $totalBytes < $minBytes) {
            return null;
        }

        // 2. Calcular rangos de bytes exactos para los N segmentos
        $rangos = self::calcularRangosMultiparte($totalBytes, $chunks);
        $partPaths = [];
        $partFps = [];
        $handles = [];
        $progresoPartes = array_fill(0, count($rangos), 0);

        $inicioTs = microtime(true);
        $ultimoEmitTs = $inicioTs;
        $ultimosBytes = 0;
        $lowSpeedPorParte = max(1024, (int) floor($lowSpeedLimit / max(1, count($rangos))));

        $mh = curl_multi_init();
        if (!$mh) {
            return null;
        }

        try {
            foreach ($rangos as $idx => [$start, $end]) {
                $pPath = $destinoPath . '.part' . $idx;
                @unlink($pPath);
                $fp = @fopen($pPath, 'wb');
                if (!$fp) {
                    throw new \RuntimeException("No se pudo abrir archivo temporal de segmento {$idx}");
                }
                $partPaths[$idx] = $pPath;
                $partFps[$idx] = $fp;

                $ch = curl_init($url);
                $opts = [
                    CURLOPT_HTTPHEADER      => [
                        'Authorization: Bearer ' . $this->token,
                        "Range: bytes={$start}-{$end}",
                    ],
                    CURLOPT_FILE            => $fp,
                    CURLOPT_CONNECTTIMEOUT  => 20,
                    CURLOPT_TIMEOUT         => $timeout,
                    CURLOPT_LOW_SPEED_LIMIT => $lowSpeedPorParte,
                    CURLOPT_LOW_SPEED_TIME  => $lowSpeedTime,
                    CURLOPT_FOLLOWLOCATION  => false,
                ];
                if (defined('CURLOPT_TCP_KEEPALIVE')) {
                    $opts[CURLOPT_TCP_KEEPALIVE] = 1;
                }
                if (defined('CURLOPT_TCP_KEEPIDLE')) {
                    $opts[CURLOPT_TCP_KEEPIDLE] = 30;
                }
                if (defined('CURLOPT_TCP_KEEPINTVL')) {
                    $opts[CURLOPT_TCP_KEEPINTVL] = 15;
                }

                if ($onProgress !== null) {
                    $opts[CURLOPT_NOPROGRESS] = false;
                    $opts[CURLOPT_PROGRESSFUNCTION] = static function (
                        $resource,
                        $dlTotal,
                        $dlNow
                    ) use (
                        $idx,
                        $totalBytes,
                        $onProgress,
                        $inicioTs,
                        &$progresoPartes,
                        &$ultimoEmitTs,
                        &$ultimosBytes
                    ): int {
                        $progresoPartes[$idx] = max(0, (int) $dlNow);
                        $ahora = microtime(true);
                        $dt = $ahora - $ultimoEmitTs;
                        $suma = (int) array_sum($progresoPartes);

                        if ($suma <= 0 || ($dt < 1.0 && $suma < $totalBytes)) {
                            return 0;
                        }

                        $deltaBytes = max(0, $suma - $ultimosBytes);
                        $bpsInst = $dt > 0 ? ($deltaBytes / $dt) : 0;
                        $dtTotal = max(0.05, $ahora - $inicioTs);
                        $bpsProm = $suma / $dtTotal;

                        $ultimoEmitTs = $ahora;
                        $ultimosBytes = $suma;

                        $onProgress([
                            'bytes_recibidos'     => min($totalBytes, $suma),
                            'bytes_totales'       => $totalBytes,
                            'mb_recibidos'        => round(min($totalBytes, $suma) / 1048576, 2),
                            'mb_totales'          => round($totalBytes / 1048576, 2),
                            'porcentaje'          => min(100, round((min($totalBytes, $suma) / $totalBytes) * 100, 1)),
                            'velocidad_kbps'      => round($bpsInst / 1024, 1),
                            'velocidad_mbps'      => round(($bpsInst * 8) / 1000000, 2),
                            'velocidad_prom_kbps' => round($bpsProm / 1024, 1),
                        ]);

                        return 0;
                    };
                }

                curl_setopt_array($ch, $opts);
                curl_multi_add_handle($mh, $ch);
                $handles[$idx] = $ch;
            }

            // 3. Ejecutar los N segmentos en paralelo
            $running = null;
            do {
                $statusExec = curl_multi_exec($mh, $running);
                if ($running > 0) {
                    $rc = curl_multi_select($mh, 0.5);
                    if ($rc === -1) {
                        usleep(50_000);
                    }
                }
            } while ($running > 0 && $statusExec === CURLM_OK);

            // 4. Validar integridad exacta de cada segmento
            $todosOk = true;
            $primerError = null;
            $primerHttp = 200;

            foreach ($handles as $idx => $ch) {
                $errno = curl_errno($ch);
                $err   = curl_error($ch);
                $http  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);

                if (isset($partFps[$idx]) && is_resource($partFps[$idx])) {
                    fclose($partFps[$idx]);
                    unset($partFps[$idx]);
                }

                [$start, $end] = $rangos[$idx];
                $esperado = ($end - $start) + 1;
                $real = is_file($partPaths[$idx]) ? (int) @filesize($partPaths[$idx]) : 0;

                if ($errno !== 0 || $http !== 206 || $real !== $esperado) {
                    $todosOk = false;
                    $primerHttp = $errno !== 0 ? 504 : ($http ?: 502);
                    $primerError = $errno !== 0
                        ? "Segmento {$idx} cURL error {$errno}: {$err}"
                        : "Segmento {$idx} incompleto (HTTP {$http}, {$real}/{$esperado} bytes)";
                }
            }

            if (!$todosOk) {
                Log::warning('StellumBridgeService::descargarPdfMultiparte fallo parcial', [
                    'indice_pdf_id' => $indicePdfId,
                    'error'         => $primerError,
                ]);

                // Si fue 429/500 transitorio en Windows/Stellum, devolver null para reintentar automáticamente en 1 solo flujo
                if (in_array($primerHttp, [429, 500, 502, 503], true)) {
                    usleep(400_000);
                    return null;
                }

                return [
                    'ok'     => false,
                    'status' => $primerHttp,
                    'error'  => $primerError ?: 'Error en descarga multiparte',
                ];
            }

            // 5. Ensamblar los N segmentos secuencialmente en el archivo destino (bajo consumo de RAM)
            $destFp = @fopen($destinoPath, 'wb');
            if (!$destFp) {
                return ['ok' => false, 'status' => 502, 'error' => 'No se pudo escribir archivo destino ensamblado'];
            }

            try {
                foreach ($partPaths as $pPath) {
                    $srcFp = @fopen($pPath, 'rb');
                    if (!$srcFp) {
                        throw new \RuntimeException('No se pudo leer segmento temporal');
                    }
                    stream_copy_to_stream($srcFp, $destFp);
                    fclose($srcFp);
                }
            } finally {
                fclose($destFp);
            }

            $ensambladoBytes = (int) @filesize($destinoPath);
            if ($ensambladoBytes !== $totalBytes) {
                @unlink($destinoPath);

                return [
                    'ok'     => false,
                    'status' => 502,
                    'error'  => "Tamaño ensamblado inconsistente ({$ensambladoBytes}/{$totalBytes} bytes)",
                ];
            }

            return ['ok' => true, 'status' => 206, 'error' => null];
        } catch (\Throwable $e) {
            Log::warning('StellumBridgeService::descargarPdfMultiparte excepción', [
                'indice_pdf_id' => $indicePdfId,
                'mensaje'       => $e->getMessage(),
            ]);

            return ['ok' => false, 'status' => 502, 'error' => $e->getMessage()];
        } finally {
            foreach ($handles as $ch) {
                if (is_resource($ch) || $ch instanceof \CurlHandle) {
                    @curl_multi_remove_handle($mh, $ch);
                    @curl_close($ch);
                }
            }
            @curl_multi_close($mh);
            foreach ($partFps as $fp) {
                if (is_resource($fp)) {
                    @fclose($fp);
                }
            }
            foreach ($partPaths as $pPath) {
                @unlink($pPath);
            }
        }
    }

    /**
     * Divide un tamaño total en N rangos contiguos [inicio, fin] (inclusive).
     *
     * @return array<int,array{0:int,1:int}>
     */
    public static function calcularRangosMultiparte(int $totalBytes, int $chunks): array
    {
        $chunks = max(1, min($chunks, $totalBytes));
        $baseSize = intdiv($totalBytes, $chunks);
        $rangos = [];
        $offset = 0;

        for ($i = 0; $i < $chunks; $i++) {
            $end = ($i === $chunks - 1) ? ($totalBytes - 1) : ($offset + $baseSize - 1);
            $rangos[] = [$offset, $end];
            $offset = $end + 1;
        }

        return $rangos;
    }

    /**
     * Genera la URL de streaming de un PDF alojado en Stellum por su id de indice_archivos_pdfs.
     */
    public function urlStreamPdf(int $indicePdfId): string
    {
        $url = $this->baseUrl . '/indice-pdfs/' . $indicePdfId . '/stream';
        if ($this->token !== '') {
            $url .= '?bridge_token=' . urlencode($this->token);
        }
        return $url;
    }

    /**
     * Solicita a Stellum rotar físicamente todos los PDFs entregables que compartan el mismo hash (o IDs)
     * y actualizar su hash en indice_archivos_pdfs.
     */
    public function rotarPdfPorHash(array $payload): array
    {
        if ($this->baseUrl === '' || !preg_match('#^https?://#i', $this->baseUrl)) {
            return ['ok' => false, 'error' => 'STELLUM_BRIDGE_URL no configurada en .env'];
        }

        try {
            $response = Http::withToken($this->token)
                ->timeout(60)
                ->post($this->baseUrl . '/indice-pdfs/rotar', $payload);

            if ($response->successful()) {
                return $response->json() ?: ['ok' => false];
            }

            return [
                'ok'     => false,
                'status' => $response->status(),
                'error'  => 'HTTP ' . $response->status(),
            ];
        } catch (\Throwable $e) {
            Log::warning('StellumBridgeService::rotarPdfPorHash error: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Envía un chunk (500-1000 operaciones) hacia Stellum para ejecución física asíncrona en cola.
     */
    public function enviarChunkAplicacion(int $ordenId, string $tipoDocumento, ?string $delegacion, int $totalItems, array $items): array
    {
        try {
            $response = Http::withToken($this->token)
                ->timeout(60)
                ->post($this->baseUrl . '/aplicar-cambios/lote', [
                    'orden_id'       => $ordenId,
                    'tipo_documento' => $tipoDocumento,
                    'delegacion'     => $delegacion,
                    'total_items'    => $totalItems,
                    'items'          => $items,
                ]);

            if ($response->successful()) {
                return $response->json() ?: ['ok' => true];
            }
            return [
                'ok'     => false,
                'status' => $response->status(),
                'error'  => $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('StellumBridgeService::enviarChunkAplicacion error: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Consulta el estado de progreso en Stellum para una orden masiva.
     */
    public function consultarEstadoOrden(int $ordenId): array
    {
        try {
            $response = Http::withToken($this->token)
                ->timeout(15)
                ->get($this->baseUrl . '/aplicar-cambios/' . $ordenId . '/estado');

            if ($response->successful()) {
                return $response->json() ?: ['ok' => false];
            }
            return ['ok' => false, 'status' => $response->status()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Consulta en Stellum únicamente las PCs y Laptops marcadas como entregadas.
     */
    public function obtenerEquiposEntregados(): array
    {
        if ($this->baseUrl === '' || !preg_match('#^https?://#i', $this->baseUrl)) {
            return [
                'ok'      => false,
                'equipos' => [],
                'error'   => 'STELLUM_BRIDGE_URL no está configurada en .env (ej. https://app.astronmx.cloud/api/captura-bridge). Recuerda ejecutar php artisan config:clear.',
            ];
        }

        try {
            $response = Http::withToken($this->token)
                ->timeout(15)
                ->get($this->baseUrl . '/equipos/entregados', [
                    'bridge_token' => $this->token,
                ]);

            if ($response->successful()) {
                return $response->json() ?: ['ok' => false, 'equipos' => []];
            }

            $jsonErr = $response->json();
            $detalle = is_array($jsonErr) && !empty($jsonErr['error']) ? ': ' . $jsonErr['error'] : '';

            return ['ok' => false, 'status' => $response->status(), 'equipos' => [], 'error' => 'HTTP ' . $response->status() . $detalle];
        } catch (\Throwable $e) {
            Log::warning('StellumBridgeService::obtenerEquiposEntregados error: ' . $e->getMessage());
            return ['ok' => false, 'equipos' => [], 'error' => $e->getMessage()];
        }
    }

    /**
     * Reenvía una petición del módulo de equipos hacia Stellum (Fuente Única de Verdad).
     */
    public function proxyEquipos(string $method, array $query = [], array $body = []): array
    {
        try {
            $query['bridge_token'] = $this->token;
            $url = $this->baseUrl . '/equipos/api?' . http_build_query($query);

            $http = Http::withToken($this->token)->timeout(25);
            $response = strtoupper($method) === 'POST'
                ? $http->post($url, $body)
                : $http->get($url);

            return [
                'status' => $response->status(),
                'body'   => $response->json() ?? ['exito' => false, 'mensaje' => $response->body()],
            ];
        } catch (\Throwable $e) {
            Log::warning('StellumBridgeService::proxyEquipos error: ' . $e->getMessage());
            return [
                'status' => 502,
                'body'   => ['exito' => false, 'mensaje' => 'No se pudo conectar con Stellum: ' . $e->getMessage()],
            ];
        }
    }

    /**
     * Descarga el archivo Excel de inventario de equipos directamente desde Stellum.
     */
    public function descargarExcelEquipos()
    {
        return Http::withToken($this->token)
            ->timeout(45)
            ->get($this->baseUrl . '/equipos/exportar-excel');
    }
}
