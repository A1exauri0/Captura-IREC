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
            if (!Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar')) {
                Schema::table('indice_archivos_pdfs', function (Blueprint $table) {
                    $table->boolean('para_trabajar')->default(true);
                });
            }

            return;
        }

        if (!Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar')) {
            // En MySQL 8, ALGORITHM=INSTANT agrega la columna con DEFAULT en milisegundos sin copiar la tabla
            try {
                DB::statement('ALTER TABLE `indice_archivos_pdfs` ADD COLUMN `para_trabajar` TINYINT(1) NOT NULL DEFAULT 1 AFTER `cacheado`, ALGORITHM=INSTANT');
            } catch (\Throwable $e) {
                DB::statement('ALTER TABLE `indice_archivos_pdfs` ADD COLUMN `para_trabajar` TINYINT(1) NOT NULL DEFAULT 1 AFTER `cacheado`');
            }
        }

        $nuevosIndices = [
            'idx_cola_delegacion_pt' => '(`para_trabajar`, `trabajado`, `asignado_a`, `tipo`, `clave_delegacion`, `sin_datos_nombre`, `anio_nombre`, `id`)',
            'idx_cola_general_pt'    => '(`para_trabajar`, `trabajado`, `asignado_a`, `tipo`, `sin_datos_nombre`, `anio_nombre`, `id`)',
            'idx_cacheado_cola_pt'   => '(`para_trabajar`, `cacheado`, `trabajado`, `asignado_a`, `tipo`, `clave_delegacion`, `sin_datos_nombre`, `anio_nombre`, `id`)',
        ];

        foreach ($nuevosIndices as $nombreIdx => $cols) {
            $existe = DB::select("SHOW INDEX FROM `indice_archivos_pdfs` WHERE Key_name = ?", [$nombreIdx]);
            if (empty($existe)) {
                try {
                    DB::statement("ALTER TABLE `indice_archivos_pdfs` ADD INDEX `{$nombreIdx}` {$cols}, ALGORITHM=INPLACE, LOCK=NONE");
                } catch (\Throwable $e) {
                    DB::statement("CREATE INDEX `{$nombreIdx}` ON `indice_archivos_pdfs` {$cols}");
                }
            }
        }

        // Eliminar los 3 índices previos sin para_trabajar para evitar sobrecosto de escritura y memoria duplicada
        foreach (['idx_cola_delegacion', 'idx_cola_general', 'idx_cacheado_cola'] as $idxViejo) {
            $existe = DB::select("SHOW INDEX FROM `indice_archivos_pdfs` WHERE Key_name = ?", [$idxViejo]);
            if (!empty($existe)) {
                try {
                    DB::statement("ALTER TABLE `indice_archivos_pdfs` DROP INDEX `{$idxViejo}`, ALGORITHM=INPLACE, LOCK=NONE");
                } catch (\Throwable $e) {
                    DB::statement("DROP INDEX `{$idxViejo}` ON `indice_archivos_pdfs`");
                }
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('indice_archivos_pdfs')) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            if (Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar')) {
                Schema::table('indice_archivos_pdfs', function (Blueprint $table) {
                    $table->dropColumn('para_trabajar');
                });
            }

            return;
        }

        // Restaurar índices originales
        $indicesOriginales = [
            'idx_cola_delegacion' => '(`trabajado`, `asignado_a`, `tipo`, `clave_delegacion`, `sin_datos_nombre`, `anio_nombre`, `id`)',
            'idx_cola_general'    => '(`trabajado`, `asignado_a`, `tipo`, `sin_datos_nombre`, `anio_nombre`, `id`)',
            'idx_cacheado_cola'   => '(`cacheado`, `trabajado`, `asignado_a`, `tipo`, `clave_delegacion`, `sin_datos_nombre`, `anio_nombre`, `id`)',
        ];

        foreach ($indicesOriginales as $nombreIdx => $cols) {
            $existe = DB::select("SHOW INDEX FROM `indice_archivos_pdfs` WHERE Key_name = ?", [$nombreIdx]);
            if (empty($existe)) {
                DB::statement("CREATE INDEX `{$nombreIdx}` ON `indice_archivos_pdfs` {$cols}");
            }
        }

        foreach (['idx_cola_delegacion_pt', 'idx_cola_general_pt', 'idx_cacheado_cola_pt'] as $idxNuevo) {
            $existe = DB::select("SHOW INDEX FROM `indice_archivos_pdfs` WHERE Key_name = ?", [$idxNuevo]);
            if (!empty($existe)) {
                DB::statement("DROP INDEX `{$idxNuevo}` ON `indice_archivos_pdfs`");
            }
        }

        if (Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar')) {
            DB::statement('ALTER TABLE `indice_archivos_pdfs` DROP COLUMN `para_trabajar`');
        }
    }
};
