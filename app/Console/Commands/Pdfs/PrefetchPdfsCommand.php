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
        {--max-cycles=250 : Máximo de ciclos antes de salir limpiamente para reciclaje de memoria}';

    protected $description = 'Pre-descarga de forma regulada los próximos PDFs pendientes desde Stellum hacia el caché local SSD.';

    public function handle(StellumBridgeService $bridge, PdfCacheService $cache): int
    {
        $buffer = (int) ($this->option('buffer') ?: config('services.stellum_bridge.pdf_prefetch_buf', 60));
        $tipo = (string) ($this->option('tipo') ?: 'sellos');
        $daemon = (bool) $this->option('daemon');
        $sleepSec = max(1, (int) $this->option('sleep'));
        $maxCycles = max(1, (int) $this->option('max-cycles'));

        $cycle = 0;
        do {
            $cycle++;
            $this->ejecutarCiclo($bridge, $cache, $buffer, $tipo, $cycle);

            if (!$daemon || $cycle >= $maxCycles) {
                break;
            }

            sleep($sleepSec);
        } while (true);

        return self::SUCCESS;
    }

    private function ejecutarCiclo(
        StellumBridgeService $bridge,
        PdfCacheService $cache,
        int $buffer,
        string $tipo,
        int $cycle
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

        // 2. Descargar los que faltan en caché SSD (de forma secuencial/regulada por worker)
        $descargados = 0;
        $yaEnCache = 0;

        foreach ($candidatos as $item) {
            $id = (int) ($item['id'] ?? 0);
            $hash = isset($item['hash']) ? (string) $item['hash'] : null;
            if ($id <= 0) {
                continue;
            }
            if ($cache->existeEnCache($id)) {
                $yaEnCache++;
                continue;
            }

            $inicio = microtime(true);
            $res = $cache->asegurarEnCache($id, null, false, $hash);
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

        if ($descargados > 0 || $cycle === 1) {
            $stats = $cache->estadisticas();
            $this->line("[prefetch] Ciclo #{$cycle}: objetivo=" . count($candidatos) . ", en_cache={$yaEnCache}, nuevos={$descargados}, total_disco={$stats['count']} ({$stats['total_mb']} MB)");
        }
    }
}
