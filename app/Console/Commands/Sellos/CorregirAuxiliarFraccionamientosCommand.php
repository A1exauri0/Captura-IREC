<?php

namespace App\Console\Commands\Sellos;

use App\Services\RutaPropuestaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CorregirAuxiliarFraccionamientosCommand extends Command
{
    protected $signature = 'sellos:corregir-auxiliar-fraccionamientos
                            {--dry-run : Solo mostrar los registros afectados sin modificar la base de datos}';

    protected $description = 'Actualiza en auditoria_sellos y archivos_muestreos el Tomo AUXILIAR a 00 y FRACCIONAMIENTOS_Y_COLONIAS al nombre del catálogo según el número de Libro.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (!Schema::hasTable('fraccionamientos_y_colonias')) {
            $this->error('La tabla fraccionamientos_y_colonias no existe en la base de datos.');
            return self::FAILURE;
        }

        // Cargar catálogo fraccionamientos_y_colonias (id => NOMBRE_NORMALIZADO)
        $catalogoFracc = [];
        foreach (DB::table('fraccionamientos_y_colonias')->get(['id', 'nombre']) as $rf) {
            $norm = $this->normalizarNombreFraccionamiento((string) $rf->nombre);
            if ($norm !== '') {
                $catalogoFracc[(int) $rf->id] = $norm;
            }
        }
        $this->info('Catálogo fraccionamientos_y_colonias cargado: ' . count($catalogoFracc) . ' registros.');

        // 1. Procesar auditoria_sellos
        $this->newLine();
        $this->info('=== 1. Revisando auditoria_sellos ===');
        $filasAud = DB::table('auditoria_sellos')
            ->where(function ($q) {
                $q->where('archivo_nuevo', 'like', '%AUXILIAR%')
                  ->orWhere('archivo_nuevo', 'like', '%FRACCIONAMIENTOS_Y_COLONIAS%');
            })
            ->orderBy('id')
            ->get([
                'id',
                'archivo_original',
                'archivo_nuevo',
                'accion',
                'ruta_origen',
                'ruta_propuesta',
                'tipo_sello',
                'lote',
                'directorio',
            ]);

        $audActualizados = 0;
        $audSinCatalogo = 0;

        foreach ($filasAud as $row) {
            $actual = preg_replace('/\.pdf$/i', '', trim((string) $row->archivo_nuevo));
            if ($actual === '') {
                continue;
            }
            $res = $this->transformarNombre($actual, $catalogoFracc);
            if ($res['sin_catalogo']) {
                $audSinCatalogo++;
                $this->warn("  [auditoria_sellos #{$row->id}] Libro '{$res['libro']}' sin coincidencia en fraccionamientos_y_colonias: {$actual}");
            }
            if (!$res['cambio']) {
                continue;
            }

            $nuevoNombre = $res['nombre'];
            $nuevaRutaPropuesta = $row->ruta_propuesta;
            if (!empty($row->ruta_propuesta)) {
                $origLimpio = preg_replace('/\.pdf$/i', '', trim((string) $row->archivo_original));
                $nuevaRutaPropuesta = RutaPropuestaService::generar('sellos', [
                    'ruta_origen'      => (string) ($row->ruta_origen ?? ''),
                    'delegacion'       => (string) ($row->directorio ?? 'GENERAL'),
                    'tipo_sello'       => (string) ($row->tipo_sello ?: 'GENERAL'),
                    'lote'             => (string) ($row->lote ?: 'LOTE_GENERAL'),
                    'directorio'       => (string) ($row->directorio ?: 'GENERAL'),
                    'archivo_original' => $origLimpio,
                    'archivo_nuevo'    => $nuevoNombre,
                ], (string) ($row->accion ?: 'validado'));
            }

            $audActualizados++;
            $this->line("  [AUD #{$row->id}] {$actual}  ==>  {$nuevoNombre}");

            if (!$dryRun) {
                DB::table('auditoria_sellos')
                    ->where('id', $row->id)
                    ->update([
                        'archivo_nuevo'  => $nuevoNombre,
                        'ruta_propuesta' => $nuevaRutaPropuesta,
                        'updated_at'     => now(),
                    ]);
            }
        }

        // 2. Procesar archivos_muestreos
        $this->newLine();
        $this->info('=== 2. Revisando archivos_muestreos ===');
        $muestActualizados = 0;

        if (Schema::hasTable('archivos_muestreos')) {
            $filasMuest = DB::table('archivos_muestreos')
                ->where(function ($q) {
                    $q->where('archivo_capturado', 'like', '%AUXILIAR%')
                      ->orWhere('archivo_capturado', 'like', '%FRACCIONAMIENTOS_Y_COLONIAS%')
                      ->orWhere('archivo_muestreo', 'like', '%AUXILIAR%')
                      ->orWhere('archivo_muestreo', 'like', '%FRACCIONAMIENTOS_Y_COLONIAS%');
                })
                ->orderBy('id')
                ->get(['id', 'archivo_capturado', 'archivo_muestreo']);

            foreach ($filasMuest as $mRow) {
                $updates = [];

                $capActual = preg_replace('/\.pdf$/i', '', trim((string) ($mRow->archivo_capturado ?? '')));
                if ($capActual !== '') {
                    $resCap = $this->transformarNombre($capActual, $catalogoFracc);
                    if ($resCap['cambio']) {
                        $updates['archivo_capturado'] = $resCap['nombre'];
                        $this->line("  [MUESTREO #{$mRow->id} capturado] {$capActual}  ==>  {$resCap['nombre']}");
                    }
                }

                $mActual = preg_replace('/\.pdf$/i', '', trim((string) ($mRow->archivo_muestreo ?? '')));
                if ($mActual !== '') {
                    $resM = $this->transformarNombre($mActual, $catalogoFracc);
                    if ($resM['cambio']) {
                        $updates['archivo_muestreo'] = $resM['nombre'];
                        $this->line("  [MUESTREO #{$mRow->id} muestreo]  {$mActual}  ==>  {$resM['nombre']}");
                    }
                }

                if (!empty($updates)) {
                    $muestActualizados++;
                    if (!$dryRun) {
                        $updates['updated_at'] = now();
                        DB::table('archivos_muestreos')
                            ->where('id', $mRow->id)
                            ->update($updates);
                    }
                }
            }
        }

        $this->newLine();
        if ($dryRun) {
            $this->warn("MODO SIMULACIÓN (--dry-run): no se modificó la BD.");
        }
        $this->info("Resumen -> auditoria_sellos: {$audActualizados} actualizados (sin catálogo: {$audSinCatalogo}) | archivos_muestreos: {$muestActualizados} actualizados.");

        return self::SUCCESS;
    }

    private function transformarNombre(string $nombre, array $catalogoFracc): array
    {
        $segs = $this->extraerSegmentos($nombre);
        if (!$segs || count($segs) !== 9) {
            return ['cambio' => false, 'nombre' => $nombre, 'sin_catalogo' => false, 'libro' => null];
        }

        $cambio = false;
        $sinCatalogo = false;
        $libro = trim((string) $segs[2]);

        // Bloque 4 (índice 3): AUXILIAR -> 00
        if (strcasecmp(trim((string) $segs[3]), 'AUXILIAR') === 0) {
            $segs[3] = '00';
            $cambio = true;
        }

        // Bloque 6 (índice 5): FRACCIONAMIENTOS_Y_COLONIAS -> catálogo por número de Libro
        if (strcasecmp(trim((string) $segs[5]), 'FRACCIONAMIENTOS_Y_COLONIAS') === 0) {
            if (ctype_digit($libro) && isset($catalogoFracc[(int) $libro])) {
                $segs[5] = $catalogoFracc[(int) $libro];
                $cambio = true;
            } else {
                $sinCatalogo = true;
            }
        }

        return [
            'cambio'       => $cambio,
            'nombre'       => implode('_', $segs),
            'sin_catalogo' => $sinCatalogo,
            'libro'        => $libro,
        ];
    }

    private function extraerSegmentos(string $nombre): ?array
    {
        $limpio = preg_replace('/\.pdf$/i', '', trim($nombre));
        $limpio = str_replace('-', '_', $limpio);
        if ($limpio === '') {
            return null;
        }
        $partes = explode('_', $limpio);
        if (count($partes) === 9) {
            return $partes;
        }
        if (count($partes) > 9) {
            $del   = $partes[0];
            $secc  = $partes[1];
            $libro = $partes[2];
            $bis   = $partes[count($partes) - 1];
            $inscr = $partes[count($partes) - 2];
            $anio  = $partes[count($partes) - 3];

            $idxVol = 4;
            for ($i = 4; $i <= count($partes) - 5; $i++) {
                if (preg_match('/^\d{2,3}$/', $partes[$i])) {
                    $idxVol = $i;
                    break;
                }
            }
            $tomo  = implode('_', array_slice($partes, 3, $idxVol - 3));
            $vol   = $partes[$idxVol] ?? '00';
            $fracc = implode('_', array_slice($partes, $idxVol + 1, count($partes) - 3 - ($idxVol + 1)));

            return [$del, $secc, $libro, $tomo, $vol, $fracc, $anio, $inscr, $bis];
        }
        return null;
    }

    private function normalizarNombreFraccionamiento(string $nombre): string
    {
        $s = mb_strtoupper(trim($nombre), 'UTF-8');
        $s = strtr($s, [
            'Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A',
            'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I',
            'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O',
            'Ú' => 'U', 'Ù' => 'U', 'Ü' => 'U', 'Û' => 'U',
        ]);
        $s = preg_replace('/[^A-Z0-9Ñ\s_]+/u', '', $s);
        $s = preg_replace('/[\s_]+/', '_', trim((string) $s));
        return trim((string) $s, '_');
    }
}
