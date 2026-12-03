<?php

namespace App\Console\Commands\Indice;

use App\Services\PdfCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MarcarParaTrabajarCommand extends Command
{
    protected $signature = 'indice:marcar-para-trabajar
                            {--min-copias=3 : Cantidad mínima de archivos con el mismo hash para marcar para_trabajar=0}
                            {--delegacion=01 : Clave de delegación de 2 dígitos (por defecto 01 = Tuxtla Gutiérrez)}
                            {--todas : Aplica a todas las delegaciones en lugar de filtrar por --delegacion}
                            {--tipo=sellos : Tipo documental en indice_archivos_pdfs}
                            {--dry-run : Solo muestra los conteos sin modificar la BD ni borrar archivos del caché SSD}
                            {--purgar-cache : Además elimina del caché SSD los PDFs con para_trabajar=0 y deja cacheado=0}
                            {--solo-purgar-cache : Solo limpia del caché SSD los PDFs que ya tienen para_trabajar=0 y deja cacheado=0}';

    protected $description = 'Marca para_trabajar=0 en indice_archivos_pdfs para grupos con N+ archivos del mismo hash y/o limpia esos archivos del caché SSD';

    public function handle(PdfCacheService $cache): int
    {
        if (!Schema::hasTable('indice_archivos_pdfs')) {
            $this->error('La tabla indice_archivos_pdfs no existe.');
            return self::FAILURE;
        }

        if (!Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar')) {
            $this->error('La columna para_trabajar no existe en indice_archivos_pdfs. Ejecuta primero: php artisan migrate');
            return self::FAILURE;
        }

        $inicio = microtime(true);
        $dryRun = (bool) $this->option('dry-run');

        // Modo exclusivo: limpiar del caché SSD solo los PDFs que ya están en para_trabajar = 0
        if ($this->option('solo-purgar-cache')) {
            $this->info($dryRun
                ? '[DRY-RUN] Simulando limpieza de caché SSD para PDFs con para_trabajar = 0...'
                : 'Limpiando caché SSD para PDFs con para_trabajar = 0...'
            );

            $purga = $cache->purgarDescartadosDeCache($dryRun);
            $seg = round(microtime(true) - $inicio, 2);

            $this->table(
                ['En disco (para_trabajar=0)', $dryRun ? 'A eliminar' : 'Eliminados', 'Omitidos (en captura)', 'MB liberados', 'cacheado->0 en BD'],
                [[
                    number_format($purga['en_disco_descartados']),
                    number_format($purga['eliminados']),
                    number_format($purga['omitidos_activos']),
                    number_format($purga['freed_mb'], 2),
                    number_format($purga['cacheado_reset_bd']),
                ]]
            );
            $this->info("Listo en {$seg}s.");

            return self::SUCCESS;
        }

        $minCopias = max(2, (int) $this->option('min-copias'));
        $tipo = trim((string) $this->option('tipo')) ?: 'sellos';
        $aplicarTodas = (bool) $this->option('todas');
        $delegacion = $aplicarTodas ? null : str_pad(trim((string) $this->option('delegacion')), 2, '0', STR_PAD_LEFT);

        $alcanceTexto = $delegacion !== null ? "delegación {$delegacion}" : 'TODAS las delegaciones';
        $this->info(($dryRun ? '[DRY-RUN] ' : '') . "Evaluando hashes con >= {$minCopias} copias (tipo={$tipo}, {$alcanceTexto})...");

        // 1. Calcular conteos exactos de los grupos que cumplen COUNT(*) >= $minCopias
        $whereSql = "tipo = ? AND hash IS NOT NULL AND hash <> ''";
        $bindings = [$tipo];
        if ($delegacion !== null) {
            $whereSql .= ' AND clave_delegacion = ?';
            $bindings[] = $delegacion;
        }

        $stats = DB::selectOne("
            SELECT
                COUNT(*) AS hashes_unicos,
                COALESCE(SUM(total_pdfs), 0) AS total_pdfs,
                COALESCE(SUM(pendientes_pdfs), 0) AS pendientes_pdfs,
                COALESCE(SUM(por_marcar), 0) AS por_marcar
            FROM (
                SELECT
                    hash,
                    COUNT(*) AS total_pdfs,
                    SUM(CASE WHEN trabajado = 0 THEN 1 ELSE 0 END) AS pendientes_pdfs,
                    SUM(CASE WHEN para_trabajar = 1 THEN 1 ELSE 0 END) AS por_marcar
                FROM indice_archivos_pdfs
                WHERE {$whereSql}
                GROUP BY hash
                HAVING COUNT(*) >= ?
            ) t
        ", array_merge($bindings, [$minCopias]));

        $hashesUnicos = (int) ($stats->hashes_unicos ?? 0);
        $totalPdfs = (int) ($stats->total_pdfs ?? 0);
        $pendientesPdfs = (int) ($stats->pendientes_pdfs ?? 0);
        $porMarcar = (int) ($stats->por_marcar ?? 0);

        $actualizados = 0;

        if (!$dryRun && $porMarcar > 0) {
            if (DB::getDriverName() === 'sqlite') {
                $subParams = array_merge($bindings, [$minCopias]);
                $outerWhere = "tipo = ? AND para_trabajar = 1";
                $outerParams = [$tipo];
                if ($delegacion !== null) {
                    $outerWhere .= ' AND clave_delegacion = ?';
                    $outerParams[] = $delegacion;
                }

                $actualizados = DB::affectingStatement("
                    UPDATE indice_archivos_pdfs
                    SET para_trabajar = 0
                    WHERE {$outerWhere}
                      AND hash IN (
                          SELECT hash
                          FROM indice_archivos_pdfs
                          WHERE {$whereSql}
                          GROUP BY hash
                          HAVING COUNT(*) >= ?
                      )
                ", array_merge($outerParams, $subParams));
            } else {
                $outerWhere = "i.tipo = ? AND i.para_trabajar = 1";
                $outerParams = [$tipo];
                if ($delegacion !== null) {
                    $outerWhere .= ' AND i.clave_delegacion = ?';
                    $outerParams[] = $delegacion;
                }

                $actualizados = DB::affectingStatement("
                    UPDATE indice_archivos_pdfs i
                    JOIN (
                        SELECT hash
                        FROM indice_archivos_pdfs
                        WHERE {$whereSql}
                        GROUP BY hash
                        HAVING COUNT(*) >= ?
                    ) d ON d.hash = i.hash
                    SET i.para_trabajar = 0
                    WHERE {$outerWhere}
                ", array_merge($bindings, [$minCopias], $outerParams));
            }
        }

        $this->table(
            ['Alcance', 'Hashes únicos (>=' . $minCopias . ')', 'Total PDFs grupo', 'Pendientes en grupo', $dryRun ? 'Se marcarían en 0' : 'Marcados en 0'],
            [[
                $alcanceTexto,
                number_format($hashesUnicos),
                number_format($totalPdfs),
                number_format($pendientesPdfs),
                number_format($dryRun ? $porMarcar : $actualizados),
            ]]
        );

        // 2. Purga opcional del caché SSD para los PDFs con para_trabajar = 0
        if ($this->option('purgar-cache')) {
            $purga = $cache->purgarDescartadosDeCache($dryRun);
            $this->line(sprintf(
                '  - Caché SSD (para_trabajar=0): %d en disco, %d %s (%.2f MB), %d omitidos activos, %d cacheado->0 en BD.',
                $purga['en_disco_descartados'],
                $purga['eliminados'],
                $dryRun ? 'a eliminar' : 'eliminados',
                $purga['freed_mb'],
                $purga['omitidos_activos'],
                $purga['cacheado_reset_bd']
            ));
        }

        $seg = round(microtime(true) - $inicio, 2);
        $this->info(($dryRun ? '[DRY-RUN] ' : '') . "Finalizado en {$seg}s.");

        return self::SUCCESS;
    }
}
