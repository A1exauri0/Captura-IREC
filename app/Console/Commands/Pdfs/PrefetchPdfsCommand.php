<?php

namespace App\Console\Commands\Pdfs;

use App\Models\ArchivoSesion;
use App\Services\PdfCacheService;
use App\Services\StellumBridgeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PrefetchPdfsCommand extends Command
{
    protected $signature = 'pdfs:prefetch
        {--buffer= : Cantidad de PDFs pendientes a mantener listos en caché SSD}
        {--tipo=sellos : Tipo documental en Stellum}
        {--daemon : Ejecutar continuamente (ideal para Supervisor)}
        {--sleep=5 : Segundos de espera entre ciclos en modo daemon}
        {--max-cycles=250 : Máximo de ciclos antes de salir limpiamente para reciclaje de memoria}
        {--concurrency=1 : Descargas paralelas durante horario laboral (06:00 a 22:00)}
        {--night-concurrency=3 : Descargas paralelas en horario nocturno (22:00 a 06:00)}
        {--solo-id= : (Uso interno) Descargar únicamente un indice_pdf_id específico}
        {--solo-hash= : (Uso interno) Hash esperado del PDF cuando se usa --solo-id}';

    protected $description = 'Pre-descarga de forma regulada los próximos PDFs pendientes desde Stellum hacia el caché local SSD.';

    public function handle(StellumBridgeService $bridge, PdfCacheService $cache): int
    {
        $soloId = (int) ($this->option('solo-id') ?: 0);
        if ($soloId > 0) {
            return $this->descargarUno($cache, $soloId, $this->option('solo-hash') ?: null);
        }

        $buffer = (int) ($this->option('buffer') ?: config('services.stellum_bridge.pdf_prefetch_buf', 60));
        $tipo = (string) ($this->option('tipo') ?: 'sellos');
        $daemon = (bool) $this->option('daemon');
        $sleepSec = max(1, (int) $this->option('sleep'));
        $maxCycles = max(1, (int) $this->option('max-cycles'));
        $dayConcurrency = max(1, min(6, (int) $this->option('concurrency')));
        $nightConcurrency = max(1, min(6, (int) $this->option('night-concurrency')));

        $cycle = 0;
        do {
            $cycle++;
            $concurrencia = $this->resolverConcurrenciaActiva($dayConcurrency, $nightConcurrency);
            $this->ejecutarCiclo($bridge, $cache, $buffer, $tipo, $cycle, $concurrencia);

            if (!$daemon || $cycle >= $maxCycles) {
                break;
            }

            sleep($sleepSec);
        } while (true);

        return self::SUCCESS;
    }

    private function resolverConcurrenciaActiva(int $dayConcurrency, int $nightConcurrency): int
    {
        $hora = (int) now()->timezone(config('app.timezone', 'America/Mexico_City'))->hour;
        $esNocturno = ($hora >= 22 || $hora < 6);

        return $esNocturno ? $nightConcurrency : $dayConcurrency;
    }

    private function descargarUno(PdfCacheService $cache, int $id, ?string $hash): int
    {
        if ($cache->existeEnCache($id)) {
            return self::SUCCESS;
        }

        $inicio = microtime(true);
        $res = $cache->asegurarEnCache($id, null, false, $hash);
        $elapsed = round(microtime(true) - $inicio, 2);

        if ($res['ok']) {
            if (!$res['cached']) {
                $mb = round(($res['bytes'] ?? 0) / 1048576, 2);
                $this->info("[prefetch] id={$id} cacheado ({$mb} MB en {$elapsed}s)");
            }
            return self::SUCCESS;
        }

        $statusErr = (int) ($res['status'] ?? 0);
        $this->warn("[prefetch] id={$id} falló (HTTP {$statusErr}): {$res['error']}");

        return $statusErr === 429 ? 42 : self::FAILURE;
    }

    private function ejecutarCiclo(
        StellumBridgeService $bridge,
        PdfCacheService $cache,
        int $buffer,
        string $tipo,
        int $cycle,
        int $concurrencia = 1
    ): void {
        // Purgar excedentes cada 10 ciclos (y en el primer ciclo)
        if ($cycle === 1 || $cycle % 10 === 0) {
            $purga = $cache->purgarExcedentes();
            if ($purga['deleted'] > 0) {
                $this->info("[prefetch] Purgados {$purga['deleted']} PDFs ({$purga['freed_mb']} MB liberados). Restantes: {$purga['remaining_files']} ({$purga['remaining_mb']} MB)");
            }
        }

        // 1. Obtener los próximos PDFs pendientes en el MISMO orden que IndiceArchivosBridgeController
        //    (en_captura primero + orden='reciente_sin_datos_al_final' por fases 01_01_..01_05_, 01_, resto)
        $resCandidatos = $cache->obtenerProximosCandidatosOrdenados($buffer, $tipo);
        if (empty($resCandidatos['ok']) && !empty($resCandidatos['error'])) {
            $this->warn('[prefetch] Stellum no respondió al índice: ' . $resCandidatos['error']);
        }

        $candidatos = $resCandidatos['items'] ?? [];

        // 2. Separar faltantes reales
        $faltantes = [];
        $yaEnCache = 0;
        foreach ($candidatos as $item) {
            $id = (int) ($item['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if ($cache->existeEnCache($id)) {
                $yaEnCache++;
                continue;
            }
            $faltantes[] = [
                'id'   => $id,
                'hash' => isset($item['hash']) ? (string) $item['hash'] : null,
            ];
        }

        $descargados = 0;

        // 3a. Modo secuencial (concurrencia = 1)
        if ($concurrencia <= 1 || count($faltantes) <= 1) {
            foreach ($faltantes as $item) {
                $id = $item['id'];
                if ($cache->existeEnCache($id)) {
                    $yaEnCache++;
                    continue;
                }

                $inicio = microtime(true);
                $res = $cache->asegurarEnCache($id, null, false, $item['hash']);
                $elapsed = round(microtime(true) - $inicio, 2);

                if ($res['ok']) {
                    if (!$res['cached']) {
                        $descargados++;
                        $mb = round(($res['bytes'] ?? 0) / 1048576, 2);
                        $this->info("[prefetch] id={$id} cacheado ({$mb} MB en {$elapsed}s)");
                    } else {
                        $yaEnCache++;
                    }
                } else {
                    $statusErr = (int) ($res['status'] ?? 0);
                    $this->warn("[prefetch] id={$id} falló (HTTP {$statusErr}): {$res['error']}");
                    if ($statusErr === 429) {
                        $this->warn('[prefetch] Stellum devolvió HTTP 429 (rate-limit); pausando 15s antes del siguiente ciclo.');
                        sleep(15);
                        break;
                    }
                }
            }
        } else {
            // 3b. Modo paralelo regulado (ej. horario nocturno 22:00-06:00 con 3 workers concurrentes)
            $descargados = $this->descargarEnParalelo($cache, $faltantes, $concurrencia);
        }

        if ($descargados > 0 || $cycle === 1) {
            $stats = $cache->estadisticas();
            $this->line("[prefetch] Ciclo #{$cycle} (concurrencia={$concurrencia}): objetivo=" . count($candidatos) . ", en_cache={$yaEnCache}, nuevos={$descargados}, total_disco={$stats['count']} ({$stats['total_mb']} MB)");
        }
    }

    /**
     * Ejecuta hasta $concurrencia descargas simultáneas usando subprocesos artisan ligeros
     * (respetando semáforo global y deteniendo si Stellum responde HTTP 429).
     */
    private function descargarEnParalelo(PdfCacheService $cache, array $faltantes, int $concurrencia): int
    {
        $phpBin = PHP_BINARY ?: 'php';
        $artisan = base_path('artisan');
        $activos = [];
        $pendientes = array_values($faltantes);
        $descargados = 0;
        $rateLimited = false;

        $lanzar = function (array $item) use ($phpBin, $artisan) {
            $cmd = [
                $phpBin,
                $artisan,
                'pdfs:prefetch',
                '--solo-id=' . $item['id'],
            ];
            if (!empty($item['hash'])) {
                $cmd[] = '--solo-hash=' . $item['hash'];
            }
            $spec = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = @proc_open($cmd, $spec, $pipes, base_path());
            if (!is_resource($proc)) {
                return null;
            }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);

            return [
                'id'    => $item['id'],
                'proc'  => $proc,
                'pipes' => $pipes,
            ];
        };

        while ((!empty($pendientes) && !$rateLimited) || !empty($activos)) {
            while (!$rateLimited && count($activos) < $concurrencia && !empty($pendientes)) {
                $next = array_shift($pendientes);
                if ($cache->existeEnCache($next['id'])) {
                    continue;
                }
                $job = $lanzar($next);
                if ($job !== null) {
                    $activos[] = $job;
                }
            }

            foreach ($activos as $idx => $job) {
                $status = proc_get_status($job['proc']);
                if ($status['running']) {
                    continue;
                }

                $stdout = trim((string) stream_get_contents($job['pipes'][1]));
                $stderr = trim((string) stream_get_contents($job['pipes'][2]));
                fclose($job['pipes'][1]);
                fclose($job['pipes'][2]);
                $exitCode = proc_close($job['proc']);
                unset($activos[$idx]);

                if ($stdout !== '') {
                    foreach (explode("\n", $stdout) as $line) {
                        $this->line(trim($line));
                    }
                }
                if ($stderr !== '') {
                    $this->warn($stderr);
                }

                if ($exitCode === 0 && $cache->existeEnCache($job['id'])) {
                    $descargados++;
                } elseif ($exitCode === 42) {
                    $rateLimited = true;
                }
            }

            if (!empty($activos)) {
                usleep(150000);
            }
        }

        if ($rateLimited) {
            $this->warn('[prefetch] Stellum devolvió HTTP 429 en descarga paralela; pausando 15s antes del siguiente ciclo.');
            sleep(15);
        }

        return $descargados;
    }
}
