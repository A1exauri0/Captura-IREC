<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('indice_archivos_pdfs')) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            if (!Schema::hasColumn('indice_archivos_pdfs', 'cacheado')) {
                Schema::table('indice_archivos_pdfs', function (Blueprint $table) {
                    $table->boolean('cacheado')->default(false);
                });
            }

            return;
        }

        if (!Schema::hasColumn('indice_archivos_pdfs', 'cacheado')) {
            // En MySQL 8, ALGORITHM=INSTANT agrega la columna con DEFAULT en milisegundos sin copiar la tabla
            try {
                DB::statement('ALTER TABLE `indice_archivos_pdfs` ADD COLUMN `cacheado` TINYINT(1) NOT NULL DEFAULT 0 AFTER `trabajado`, ALGORITHM=INSTANT');
            } catch (\Throwable $e) {
                DB::statement('ALTER TABLE `indice_archivos_pdfs` ADD COLUMN `cacheado` TINYINT(1) NOT NULL DEFAULT 0 AFTER `trabajado`');
            }
        }

        $indices = DB::select("SHOW INDEX FROM `indice_archivos_pdfs` WHERE Key_name = 'idx_cacheado_cola'");
        if (empty($indices)) {
            DB::statement('CREATE INDEX `idx_cacheado_cola` ON `indice_archivos_pdfs` (`cacheado`, `trabajado`, `asignado_a`, `tipo`, `clave_delegacion`, `sin_datos_nombre`, `anio_nombre`, `id`)');
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('indice_archivos_pdfs')) {
            return;
        }

        $indices = DB::select("SHOW INDEX FROM `indice_archivos_pdfs` WHERE Key_name = 'idx_cacheado_cola'");
        if (!empty($indices)) {
            DB::statement('DROP INDEX `idx_cacheado_cola` ON `indice_archivos_pdfs`');
        }

        if (Schema::hasColumn('indice_archivos_pdfs', 'cacheado')) {
            DB::statement('ALTER TABLE `indice_archivos_pdfs` DROP COLUMN `cacheado`');
        }
    }
};
