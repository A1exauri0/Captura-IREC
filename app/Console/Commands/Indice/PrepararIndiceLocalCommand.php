<?php

namespace App\Console\Commands\Indice;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PrepararIndiceLocalCommand extends Command
{
    protected $signature = 'indice:preparar
                            {--solo-estado : Solo sincroniza trabajado, asignado_a, cacheado y hashes rotados (ideal para la pausa corta)}
                            {--sincronizar-cache : Solo enlaza los PDFs ya descargados en la carpeta de caché SSD con la columna cacheado=1}
                            {--purgar-completadas : Respalda sesiones completadas en archivos_sesiones_historico y las borra de archivos_sesiones}';

    protected $description = 'Sincroniza trabajado/asignado_a/cacheado/hashes en indice_archivos_pdfs local y opcionalmente purga sesiones completadas';

    public function handle(): int
    {
        if (!Schema::hasTable('indice_archivos_pdfs')) {
            $this->error('La tabla indice_archivos_pdfs no existe. Importa primero el archivo SQL o ejecuta php artisan migrate.');
            return self::FAILURE;
        }

        $inicio = microtime(true);

        // Modo rápido exclusivo: solo enlazar PDFs cacheados en disco SSD con indice_archivos_pdfs.cacheado
        if ($this->option('sincronizar-cache')) {
            $syncCache = app(\App\Services\PdfCacheService::class)->sincronizarCacheadosEnBd();
            $seg = round(microtime(true) - $inicio, 2);
            $this->info("Caché SSD sincronizado en {$seg}s: {$syncCache['en_disco']} PDF(s) encontrados en disco, {$syncCache['marcados']} marcados nuevos con cacheado=1.");
            return self::SUCCESS;
        }

        $this->info('Sincronizando estado en indice_archivos_pdfs...');

        // 1. Marcar trabajados por indice_pdf_id en auditoria_sellos (sin contar rotar_pagina)
        $u1 = DB::affectingStatement("
            UPDATE indice_archivos_pdfs i
            JOIN (
                SELECT indice_pdf_id, MIN(created_at) AS creado, MIN(user_id) AS usuario
                FROM auditoria_sellos
                WHERE indice_pdf_id IS NOT NULL
                  AND COALESCE(accion, '') <> 'rotar_pagina'
                GROUP BY indice_pdf_id
            ) a ON a.indice_pdf_id = i.id
            SET i.trabajado = 1,
                i.trabajado_en = COALESCE(i.trabajado_en, a.creado, NOW()),
                i.trabajado_por = COALESCE(i.trabajado_por, a.usuario),
                i.asignado_a = NULL,
                i.asignado_en = NULL
            WHERE i.trabajado = 0
        ");
        $this->line("  - Trabajados marcados por auditoria_sellos (indice_pdf_id): {$u1}");

        // 2. Marcar trabajados por nombre (registros históricos sin indice_pdf_id)
        $u2 = DB::affectingStatement("
            UPDATE indice_archivos_pdfs i
            JOIN auditoria_sellos a
              ON a.indice_pdf_id IS NULL
             AND COALESCE(a.accion, '') <> 'rotar_pagina'
             AND i.nombre IN (a.archivo_original, CONCAT(a.archivo_original, '.pdf'), CONCAT(a.archivo_original, '.PDF'))
            SET i.trabajado = 1,
                i.trabajado_en = COALESCE(i.trabajado_en, a.created_at, NOW()),
                i.trabajado_por = COALESCE(i.trabajado_por, a.user_id),
                i.asignado_a = NULL,
                i.asignado_en = NULL
            WHERE i.trabajado = 0
        ");
        $this->line("  - Trabajados marcados por auditoria_sellos (archivo_original): {$u2}");

        // 3. Marcar trabajados por sesiones completadas
        if (Schema::hasTable('archivos_sesiones')) {
            $u3 = DB::affectingStatement("
                UPDATE indice_archivos_pdfs i
                JOIN archivos_sesiones s
                  ON s.indice_pdf_id = i.id
                 AND s.estado = 'completado'
                SET i.trabajado = 1,
                    i.trabajado_en = COALESCE(i.trabajado_en, s.completado_en, s.updated_at, NOW()),
                    i.trabajado_por = COALESCE(i.trabajado_por, s.user_id),
                    i.asignado_a = NULL,
                    i.asignado_en = NULL
                WHERE i.trabajado = 0
            ");
            $this->line("  - Trabajados marcados por archivos_sesiones (completado): {$u3}");

            // 4. Sincronizar asignaciones activas (en_captura / pospuesto)
            DB::statement('UPDATE indice_archivos_pdfs SET asignado_a = NULL, asignado_en = NULL WHERE asignado_a IS NOT NULL');
            $u4 = DB::affectingStatement("
                UPDATE indice_archivos_pdfs i
                JOIN archivos_sesiones s
                  ON s.indice_pdf_id = i.id
                 AND s.estado IN ('en_captura', 'pospuesto')
                SET i.asignado_a = s.user_id,
                    i.asignado_en = COALESCE(s.tomado_en, s.created_at, NOW())
                WHERE i.trabajado = 0
            ");
            $this->line("  - Asignaciones activas sincronizadas (en_captura/pospuesto): {$u4}");
        }

        // 5. Aplicar hashes nuevos de solicitudes_rotacion aplicadas después del dump
        if (Schema::hasTable('solicitudes_rotacion')) {
            $u5 = DB::affectingStatement("
                UPDATE indice_archivos_pdfs i
                JOIN (
                    SELECT indice_pdf_id, SUBSTRING_INDEX(GROUP_CONCAT(hash_nuevo ORDER BY id DESC), ',', 1) AS ultimo_hash
                    FROM solicitudes_rotacion
                    WHERE indice_pdf_id IS NOT NULL
                      AND hash_nuevo IS NOT NULL
                      AND hash_nuevo <> ''
                      AND estado <> 'rechazada'
                    GROUP BY indice_pdf_id
                ) r ON r.indice_pdf_id = i.id
                SET i.hash = r.ultimo_hash
                WHERE COALESCE(i.hash, '') <> r.ultimo_hash
            ");
            $this->line("  - Hashes actualizados desde solicitudes_rotacion: {$u5}");
        }

        // 5.5. Enlazar PDFs físicos ya descargados en la carpeta de caché SSD con cacheado = 1
        if (Schema::hasColumn('indice_archivos_pdfs', 'cacheado')) {
            $syncCache = app(\App\Services\PdfCacheService::class)->sincronizarCacheadosEnBd();
            $this->line("  - Caché SSD enlazado: {$syncCache['en_disco']} PDF(s) en disco ({$syncCache['marcados']} marcados nuevos con cacheado=1)");
        }

        // 6. Purga opcional de sesiones completadas (con respaldo previo en archivos_sesiones_historico)
        if ($this->option('purgar-completadas') && Schema::hasTable('archivos_sesiones')) {
            if (!Schema::hasTable('archivos_sesiones_historico')) {
                DB::statement('CREATE TABLE `archivos_sesiones_historico` LIKE `archivos_sesiones`');
            }
            $respaldadas = DB::affectingStatement("
                INSERT IGNORE INTO archivos_sesiones_historico
                SELECT * FROM archivos_sesiones WHERE estado = 'completado'
            ");
            $borradas = DB::table('archivos_sesiones')->where('estado', 'completado')->delete();
            $this->info("  - Sesiones completadas respaldadas: {$respaldadas} | borradas de archivos_sesiones: {$borradas}");
        }

        // 7. Resumen final
        $tieneParaTrabajar = Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar');
        $condParaTrabajar = $tieneParaTrabajar ? 'AND para_trabajar = 1' : '';
        $exprExcluidos = $tieneParaTrabajar ? 'SUM(para_trabajar = 0)' : '0';

        $res = DB::table('indice_archivos_pdfs')->selectRaw("
            COUNT(*) AS total,
            SUM(trabajado = 1) AS trabajados,
            SUM(trabajado = 0 AND asignado_a IS NOT NULL) AS asignados,
            SUM(trabajado = 0 AND asignado_a IS NULL {$condParaTrabajar}) AS pendientes,
            SUM(trabajado = 0 AND asignado_a IS NULL AND clave_delegacion = '01' {$condParaTrabajar}) AS pendientes_tuxtla,
            {$exprExcluidos} AS excluidos
        ")->first();

        $seg = round(microtime(true) - $inicio, 2);
        $this->newLine();
        $this->table(
            ['Total', 'Trabajados', 'Asignados', 'Pendientes', 'Pendientes Tuxtla (01)', 'Excluidos (para_trabajar=0)'],
            [[
                number_format((int) ($res->total ?? 0)),
                number_format((int) ($res->trabajados ?? 0)),
                number_format((int) ($res->asignados ?? 0)),
                number_format((int) ($res->pendientes ?? 0)),
                number_format((int) ($res->pendientes_tuxtla ?? 0)),
                number_format((int) ($res->excluidos ?? 0)),
            ]]
        );
        $this->info("Listo en {$seg}s.");

        return self::SUCCESS;
    }
}
