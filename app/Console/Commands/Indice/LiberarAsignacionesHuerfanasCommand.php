<?php

namespace App\Console\Commands\Indice;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LiberarAsignacionesHuerfanasCommand extends Command
{
    protected $signature = 'indice:liberar-huerfanos {--minutos=15 : Minutos de gracia para asignaciones sin sesión}';

    protected $description = 'Libera PDFs con asignado_a en indice_archivos_pdfs cuya sesión ya no existe o expiró';

    public function handle(): int
    {
        if (!Schema::hasTable('indice_archivos_pdfs') || !Schema::hasTable('archivos_sesiones')) {
            return self::SUCCESS;
        }

        $minutos = max(5, (int) $this->option('minutos'));

        // 1. Eliminar sesiones en_captura expiradas (que no estén pospuestas)
        $expiradasIds = DB::table('archivos_sesiones')
            ->where('estado', 'en_captura')
            ->whereNotNull('expira_en')
            ->where('expira_en', '<', now())
            ->pluck('indice_pdf_id')
            ->filter()
            ->values()
            ->all();

        $borradasExp = DB::table('archivos_sesiones')
            ->where('estado', 'en_captura')
            ->whereNotNull('expira_en')
            ->where('expira_en', '<', now())
            ->delete();

        if (!empty($expiradasIds)) {
            DB::table('indice_archivos_pdfs')
                ->whereIn('id', $expiradasIds)
                ->where('trabajado', 0)
                ->update([
                    'asignado_a'  => null,
                    'asignado_en' => null,
                ]);
        }

        // 2. Liberar registros en indice_archivos_pdfs marcados como asignados sin sesión activa correspondiente
        $liberadosHuerfanos = DB::affectingStatement("
            UPDATE indice_archivos_pdfs i
            LEFT JOIN archivos_sesiones s
              ON s.indice_pdf_id = i.id
             AND s.user_id = i.asignado_a
             AND s.estado IN ('en_captura', 'pospuesto')
            SET i.asignado_a = NULL,
                i.asignado_en = NULL
            WHERE i.trabajado = 0
              AND i.asignado_a IS NOT NULL
              AND s.id IS NULL
              AND (i.asignado_en IS NULL OR i.asignado_en < DATE_SUB(NOW(), INTERVAL ? MINUTE))
        ", [$minutos]);

        $this->info("Sesiones expiradas eliminadas: {$borradasExp} | Asignaciones huérfanas liberadas: {$liberadosHuerfanos}");

        return self::SUCCESS;
    }
}
