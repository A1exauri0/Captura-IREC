<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('indice_archivos_pdfs')) {
            return;
        }

        DB::statement("
            CREATE TABLE `indice_archivos_pdfs` (
              `id`               BIGINT UNSIGNED NOT NULL,
              `hash`             VARCHAR(64)  NULL DEFAULT NULL,
              `delegacion`       VARCHAR(100) NULL DEFAULT NULL,
              `paginas`          INT UNSIGNED NULL DEFAULT NULL,
              `ruta`             TEXT NOT NULL,
              `nombre`           VARCHAR(255) NOT NULL,
              `tipo`             VARCHAR(50)  NOT NULL,
              `clasificacion`    VARCHAR(50)  NOT NULL DEFAULT 'entregable',
              `observaciones`    TEXT NULL,
              `created_at`       TIMESTAMP NULL DEFAULT NULL,
              `updated_at`       TIMESTAMP NULL DEFAULT NULL,
              `trabajado`        TINYINT(1) NOT NULL DEFAULT 0,
              `trabajado_en`     TIMESTAMP NULL DEFAULT NULL,
              `trabajado_por`    BIGINT UNSIGNED NULL DEFAULT NULL,
              `asignado_a`       BIGINT UNSIGNED NULL DEFAULT NULL,
              `asignado_en`      TIMESTAMP NULL DEFAULT NULL,
              `clave_delegacion` CHAR(2) GENERATED ALWAYS AS (
                  CASE WHEN `nombre` REGEXP '^[0-9]{2}[_-]' THEN LEFT(`nombre`, 2) ELSE NULL END
              ) STORED,
              `sin_datos_nombre` TINYINT(1) GENERATED ALWAYS AS (
                  CASE WHEN `nombre` LIKE '__\\\\_00\\\\_00\\\\_00\\\\_00\\\\_00\\\\_%'
                         OR `nombre` LIKE '__\\\\_00\\\\_000\\\\_00\\\\_00\\\\_00\\\\_%'
                         OR `nombre` LIKE '__\\\\_00\\\\_00\\\\_00\\\\_00\\\\_%'
                       THEN 1 ELSE 0 END
              ) STORED,
              `anio_nombre` SMALLINT UNSIGNED GENERATED ALWAYS AS (
                  CASE WHEN REGEXP_LIKE(SUBSTRING_INDEX(SUBSTRING_INDEX(`nombre`, '_', -3), '_', 1), '^(18|19|20)[0-9]{2}$')
                        AND CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(`nombre`, '_', -3), '_', 1) AS UNSIGNED) <= 2030
                       THEN CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(`nombre`, '_', -3), '_', 1) AS UNSIGNED)
                       ELSE 0 END
              ) STORED,
              PRIMARY KEY (`id`),
              KEY `idx_cola_delegacion` (`trabajado`, `asignado_a`, `tipo`, `clave_delegacion`, `sin_datos_nombre`, `anio_nombre`, `id`),
              KEY `idx_cola_general`    (`trabajado`, `asignado_a`, `tipo`, `sin_datos_nombre`, `anio_nombre`, `id`),
              KEY `idx_hash`            (`hash`),
              KEY `idx_nombre`          (`nombre`),
              KEY `idx_asignado`        (`asignado_a`, `asignado_en`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('indice_archivos_pdfs');
    }
};
