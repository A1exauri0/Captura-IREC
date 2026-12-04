<?php

namespace App\Console\Commands\Pdfs;

use App\Services\PdfCacheService;
use Illuminate\Console\Command;

class PurgarCachePdfsCommand extends Command
{
    protected $signature = 'pdfs:purgar-cache';

    protected $description = 'Purga del caché SSD los PDFs expirados, descartados, completados (>1h) y excedentes de cuota (sin tocar archivos en captura).';

    public function handle(PdfCacheService $cache): int
    {
        $res = $cache->purgarExcedentes();

        $this->line(sprintf(
            '[%s] Purga caché SSD: eliminados=%d, liberados=%.2f MB, restantes=%d (%.2f MB)',
            now()->format('Y-m-d H:i:s'),
            $res['deleted'],
            $res['freed_mb'],
            $res['remaining_files'],
            $res['remaining_mb']
        ));

        return self::SUCCESS;
    }
}
