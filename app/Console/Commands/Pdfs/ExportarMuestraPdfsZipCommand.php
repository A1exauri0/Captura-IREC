<?php

namespace App\Console\Commands\Pdfs;

use App\Services\PdfCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class ExportarMuestraPdfsZipCommand extends Command
{
    protected $signature = 'pdfs:exportar-muestra-zip
                            {--por-categoria=10 : Máximo de PDFs por categoría (0 = todos sin límite)}
                            {--categorias=todas : Categorías separadas por coma: primera_segunda,seccion_escritura,mas_3_sellos,hojas_dobladas,auxiliar}
                            {--solo-cache : Solo incluir PDFs que ya estén en el caché SSD local (no descargar de Stellum)}
                            {--salida= : Ruta de salida del ZIP (default: storage/app/exports/muestra_pdfs_YYYYMMDD_HHMMSS.zip)}
                            {--dry-run : Muestra el conteo por categoría sin generar el ZIP}';

    protected $description = 'Empaqueta en un ZIP PDFs de muestra organizados por carpetas (primera y segunda, sección vs escritura, >3 sellos, hojas dobladas, AUXILIAR) con resumen CSV';

    private array $carpetas = [
        'primera_segunda'   => '01_primera_y_segunda',
        'seccion_escritura' => '02_seccion_no_coincide_escritura',
        'mas_3_sellos'      => '03_mas_de_3_sellos',
        'hojas_dobladas'    => '04_hojas_dobladas',
        'auxiliar'          => '05_sello_auxiliar',
    ];

    public function handle(PdfCacheService $cache): int
    {
        if (!Schema::hasTable('auditoria_sellos')) {
            $this->error('La tabla auditoria_sellos no existe.');
            return self::FAILURE;
        }

        if (!$this->option('dry-run') && !class_exists(ZipArchive::class)) {
            $this->error('La extensión PHP ZipArchive no está habilitada.');
            return self::FAILURE;
        }

        $limite = max(0, (int) $this->option('por-categoria'));
        $soloCache = (bool) $this->option('solo-cache');
        $dryRun = (bool) $this->option('dry-run');

        $catOpt = strtolower(trim((string) $this->option('categorias')));
        if ($catOpt === '' || $catOpt === 'todas') {
            $seleccionadas = array_keys($this->carpetas);
        } else {
            $seleccionadas = array_values(array_filter(
                array_map('trim', explode(',', $catOpt)),
                fn ($c) => isset($this->carpetas[$c])
            ));
            if (empty($seleccionadas)) {
                $this->error('Categorías inválidas. Opciones: ' . implode(', ', array_keys($this->carpetas)));
                return self::FAILURE;
            }
        }

        $this->info('Consultando candidatos en auditoria_sellos...');
        $candidatosPorCat = [];
        $resumenTabla = [];

        foreach ($seleccionadas as $cat) {
            $lista = $this->obtenerCandidatos($cat);
            // Priorizar los que ya están en caché SSD para descarga instantánea
            usort($lista, function ($a, $b) use ($cache) {
                $aCache = ($a['indice_pdf_id'] > 0 && $cache->existeEnCache($a['indice_pdf_id'])) ? 0 : 1;
                $bCache = ($b['indice_pdf_id'] > 0 && $cache->existeEnCache($b['indice_pdf_id'])) ? 0 : 1;
                if ($aCache !== $bCache) {
                    return $aCache <=> $bCache;
                }
                return $b['auditoria_id'] <=> $a['auditoria_id'];
            });

            $enCache = 0;
            foreach ($lista as $item) {
                if ($item['indice_pdf_id'] > 0 && $cache->existeEnCache($item['indice_pdf_id'])) {
                    $enCache++;
                }
            }

            $candidatosPorCat[$cat] = $lista;
            $aExportar = $limite > 0 ? min($limite, count($lista)) : count($lista);
            $resumenTabla[] = [
                $this->carpetas[$cat],
                count($lista),
                $enCache,
                $aExportar,
            ];
        }

        $this->table(['Carpeta / Categoría', 'Encontrados (únicos)', 'Ya en Caché SSD', 'A incluir (límite)'], $resumenTabla);

        if ($dryRun) {
            $this->warn('[DRY-RUN] No se generó ningún ZIP. Quita --dry-run para crear el archivo.');
            return self::SUCCESS;
        }

        $dirExports = storage_path('app/exports');
        if (!is_dir($dirExports)) {
            @mkdir($dirExports, 0775, true);
        }

        $rutaSalida = trim((string) $this->option('salida'));
        if ($rutaSalida === '') {
            $rutaSalida = $dirExports . DIRECTORY_SEPARATOR . 'muestra_pdfs_' . date('Ymd_His') . '.zip';
        } else {
            $dirOut = dirname($rutaSalida);
            if (!is_dir($dirOut)) {
                @mkdir($dirOut, 0775, true);
            }
        }

        if (!is_writable(dirname($rutaSalida))) {
            $fallback = sys_get_temp_dir() . DIRECTORY_SEPARATOR . basename($rutaSalida);
            $this->warn("Directorio sin permiso de escritura (" . dirname($rutaSalida) . "), usando ruta temporal: {$fallback}");
            $rutaSalida = $fallback;
        }

        $zip = new ZipArchive();
        if ($zip->open($rutaSalida, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("No se pudo crear el archivo ZIP en: {$rutaSalida}");
            return self::FAILURE;
        }
        // Inicializar ZIP vacío
        $zip->addFromString('.init', '');
        $zip->close();

        $csvFilas = [];
        $csvFilas[] = [
            'Categoria',
            'AuditoriaID',
            'IndicePdfID',
            'ArchivoOriginal',
            'ArchivoNuevo',
            'Hash',
            'CodigoInconsistencia',
            'Comentario',
            'RutaOrigen',
            'OrigenArchivo',
            'NombreEnZip',
        ];

        $totalAgregados = 0;
        $totalOmitidos = 0;

        foreach ($seleccionadas as $cat) {
            $carpeta = $this->carpetas[$cat];
            $lista = $candidatosPorCat[$cat] ?? [];
            $agregadosCat = 0;
            $nombresEnCarpeta = [];

            $this->line("\nProcesando <info>{$carpeta}</info>...");

            foreach ($lista as $item) {
                if ($limite > 0 && $agregadosCat >= $limite) {
                    break;
                }

                $res = $this->resolverArchivoFisico($item, $cache, $soloCache);
                if (!$res || !is_file($res['path'])) {
                    $totalOmitidos++;
                    continue;
                }

                $base = trim((string) ($item['archivo_original'] ?: $item['archivo_nuevo'] ?: ('pdf_' . $item['auditoria_id'])));
                $base = basename(str_replace('\\', '/', $base));
                if (!str_ends_with(strtolower($base), '.pdf')) {
                    $base .= '.pdf';
                }

                $entryFile = $base;
                if (isset($nombresEnCarpeta[strtolower($entryFile)])) {
                    $sinExt = preg_replace('/\.pdf$/i', '', $base);
                    $entryFile = "{$sinExt}_ID{$item['auditoria_id']}.pdf";
                }
                $nombresEnCarpeta[strtolower($entryFile)] = true;

                $rutaEnZip = $carpeta . '/' . $entryFile;

                // Abrir, escribir y cerrar inmediatamente para evitar que una purga concurrente del caché borre el PDF antes de close()
                if (!is_file($res['path']) || !is_readable($res['path'])) {
                    $totalOmitidos++;
                    continue;
                }
                if ($zip->open($rutaSalida, ZipArchive::CREATE) !== true) {
                    $this->error("No se pudo reabrir el ZIP: {$rutaSalida}");
                    return self::FAILURE;
                }
                $zip->addFile($res['path'], $rutaEnZip);
                if (defined('ZipArchive::CM_STORE')) {
                    $zip->setCompressionName($rutaEnZip, ZipArchive::CM_STORE);
                }
                if ($zip->close() !== true) {
                    $this->warn("  ! No se pudo escribir {$rutaEnZip} (el archivo desapareció durante el empaquetado), omitiendo...");
                    $totalOmitidos++;
                    continue;
                }

                $csvFilas[] = [
                    $carpeta,
                    $item['auditoria_id'],
                    $item['indice_pdf_id'],
                    $item['archivo_original'],
                    $item['archivo_nuevo'],
                    $item['hash'],
                    $item['inconsistencia_codigo'],
                    $item['comentario'],
                    $item['ruta_origen'],
                    $res['origen'],
                    $rutaEnZip,
                ];

                $agregadosCat++;
                $totalAgregados++;
                $this->line("  + [{$res['origen']}] {$rutaEnZip}");
            }

            $this->info("  => {$agregadosCat} PDF(s) agregados en {$carpeta}");
        }

        // Agregar resumen_muestra.csv (UTF-8 con BOM para Excel) y eliminar marcador .init
        $csvHandle = fopen('php://temp', 'r+');
        fwrite($csvHandle, "\xEF\xBB\xBF");
        foreach ($csvFilas as $fila) {
            fputcsv($csvHandle, $fila);
        }
        rewind($csvHandle);
        $csvContenido = stream_get_contents($csvHandle);
        fclose($csvHandle);

        if ($zip->open($rutaSalida, ZipArchive::CREATE) === true) {
            $zip->deleteName('.init');
            $zip->addFromString('resumen_muestra.csv', (string) $csvContenido);
            $zip->close();
        }

        if ($totalAgregados === 0) {
            @unlink($rutaSalida);
            $this->warn('No se pudo agregar ningún PDF al ZIP (verifica caché SSD, VPN o quita --solo-cache).');
            return self::FAILURE;
        }

        $mb = round(((int) @filesize($rutaSalida)) / 1048576, 2);
        $this->newLine();
        $this->info("ZIP generado exitosamente: {$rutaSalida}");
        $this->info("Total PDFs incluidos: {$totalAgregados} | Omitidos/no encontrados: {$totalOmitidos} | Tamaño: {$mb} MB");

        return self::SUCCESS;
    }

    /**
     * Obtiene la lista deduplicada de candidatos para cada una de las 5 categorías.
     *
     * @return array<int, array<string, mixed>>
     */
    private function obtenerCandidatos(string $categoria): array
    {
        $rows = collect();

        if ($categoria === 'primera_segunda') {
            // Hashes que aparecen tanto en Sección 01 como en Sección 02
            $hashes = DB::table('auditoria_sellos')
                ->select('hash')
                ->whereNotNull('hash')->where('hash', '!=', '')
                ->whereNotNull('archivo_nuevo')
                ->groupBy('hash')
                ->havingRaw("SUM(CASE WHEN archivo_nuevo REGEXP '^[0-9]{2}_01_' THEN 1 ELSE 0 END) > 0 AND SUM(CASE WHEN archivo_nuevo REGEXP '^[0-9]{2}_02_' THEN 1 ELSE 0 END) > 0")
                ->pluck('hash')
                ->all();

            if (!empty($hashes)) {
                $rows = DB::table('auditoria_sellos')
                    ->whereIn('hash', $hashes)
                    ->orderByDesc('id')
                    ->get(['id', 'indice_pdf_id', 'archivo_original', 'archivo_nuevo', 'hash', 'ruta_origen', 'ruta', 'inconsistencia_codigo', 'inconsistencia_comentario', 'detalles']);
            }
        } elseif ($categoria === 'seccion_escritura') {
            // Una sección cuyo nombre original no coincide con la sección capturada o marcado como inconsistencia de coincidencia/indexación
            $rows = DB::table('auditoria_sellos')
                ->where(function ($q) {
                    $q->whereIn('inconsistencia_codigo', ['AC', 'NC', 'EI'])
                      ->orWhereRaw("archivo_original REGEXP '^[0-9]{2}_0[1-9]_' AND archivo_nuevo REGEXP '^[0-9]{2}_0[1-9]_' AND SUBSTRING(archivo_original, 4, 2) != SUBSTRING(archivo_nuevo, 4, 2)")
                      ->orWhereRaw("LOWER(COALESCE(inconsistencia_comentario, '')) LIKE '%escritura%'")
                      ->orWhereRaw("LOWER(COALESCE(inconsistencia_comentario, '')) LIKE '%no coincide%'");
                })
                ->orderByDesc('id')
                ->get(['id', 'indice_pdf_id', 'archivo_original', 'archivo_nuevo', 'hash', 'ruta_origen', 'ruta', 'inconsistencia_codigo', 'inconsistencia_comentario', 'detalles']);
        } elseif ($categoria === 'mas_3_sellos') {
            // PDFs con más de 3 sellos registrados en auditoria_sellos
            $archivosMas3 = DB::table('auditoria_sellos')
                ->select('archivo_original')
                ->whereNotNull('archivo_original')->where('archivo_original', '!=', '')
                ->whereIn(DB::raw('LOWER(accion)'), ['validado', 'renombrado', 'renombrar', 'duplicado'])
                ->groupBy('archivo_original')
                ->havingRaw('COUNT(*) > 3')
                ->pluck('archivo_original')
                ->all();

            if (!empty($archivosMas3)) {
                $rows = DB::table('auditoria_sellos')
                    ->whereIn('archivo_original', $archivosMas3)
                    ->orderByDesc('id')
                    ->get(['id', 'indice_pdf_id', 'archivo_original', 'archivo_nuevo', 'hash', 'ruta_origen', 'ruta', 'inconsistencia_codigo', 'inconsistencia_comentario', 'detalles']);
            }
        } elseif ($categoria === 'hojas_dobladas') {
            // Inconsistencia HD / Hojas Dobladas
            $rows = DB::table('auditoria_sellos')
                ->where(function ($q) {
                    $q->where('inconsistencia_codigo', 'HD')
                      ->orWhereRaw("LOWER(COALESCE(inconsistencia_comentario, '')) LIKE '%hojas dobladas%'")
                      ->orWhereRaw("LOWER(COALESCE(inconsistencia_comentario, '')) LIKE '%hoja doblada%'");
                })
                ->orderByDesc('id')
                ->get(['id', 'indice_pdf_id', 'archivo_original', 'archivo_nuevo', 'hash', 'ruta_origen', 'ruta', 'inconsistencia_codigo', 'inconsistencia_comentario', 'detalles']);
        } elseif ($categoria === 'auxiliar') {
            // Sello cuyo tomo/nombre contiene AUXILIAR
            $rows = DB::table('auditoria_sellos')
                ->where(function ($q) {
                    $q->where('archivo_nuevo', 'like', '%AUXILIAR%')
                      ->orWhere('archivo_original', 'like', '%AUXILIAR%');
                })
                ->orderByDesc('id')
                ->get(['id', 'indice_pdf_id', 'archivo_original', 'archivo_nuevo', 'hash', 'ruta_origen', 'ruta', 'inconsistencia_codigo', 'inconsistencia_comentario', 'detalles']);
        }

        // Deduplicar por hash (o por archivo_original si no tiene hash)
        $vistos = [];
        $resultado = [];

        foreach ($rows as $r) {
            $hash = strtolower(trim((string) ($r->hash ?? '')));
            $clave = $hash !== '' ? ('h:' . $hash) : ('f:' . strtolower(trim((string) ($r->archivo_original ?: $r->id))));
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;

            $indiceId = (int) ($r->indice_pdf_id ?? 0);
            $rutaOrigen = trim((string) ($r->ruta_origen ?: $r->ruta ?: ''));
            if ($indiceId <= 0 && str_starts_with($rutaOrigen, 'stellum:')) {
                $indiceId = (int) substr($rutaOrigen, 8);
            }

            $resultado[] = [
                'auditoria_id'          => (int) $r->id,
                'indice_pdf_id'         => $indiceId,
                'archivo_original'      => (string) ($r->archivo_original ?? ''),
                'archivo_nuevo'         => (string) ($r->archivo_nuevo ?? ''),
                'hash'                  => $hash,
                'ruta_origen'           => $rutaOrigen,
                'inconsistencia_codigo' => (string) ($r->inconsistencia_codigo ?? ''),
                'comentario'            => trim((string) ($r->inconsistencia_comentario ?: $r->detalles ?: '')),
            ];
        }

        return $resultado;
    }

    /**
     * Resuelve el archivo físico: 1) Caché SSD / by_hash, 2) Ruta local/VPN directa, 3) Descarga Stellum (si no --solo-cache).
     *
     * @return array{path:string,origen:string}|null
     */
    private function resolverArchivoFisico(array $item, PdfCacheService $cache, bool $soloCache): ?array
    {
        $indiceId = (int) ($item['indice_pdf_id'] ?? 0);
        $hash = (string) ($item['hash'] ?? '');
        $rutaOrigen = (string) ($item['ruta_origen'] ?? '');

        // Si falta indice_pdf_id, intentar localizarlo en indice_archivos_pdfs local
        if ($indiceId <= 0 && Schema::hasTable('indice_archivos_pdfs')) {
            if ($hash !== '') {
                $indiceId = (int) (DB::table('indice_archivos_pdfs')->where('hash', $hash)->value('id') ?? 0);
            }
            if ($indiceId <= 0 && $item['archivo_original'] !== '') {
                $sinExt = preg_replace('/\.pdf$/i', '', $item['archivo_original']);
                $indiceId = (int) (DB::table('indice_archivos_pdfs')
                    ->whereIn('nombre', [$sinExt, $sinExt . '.pdf', $sinExt . '.PDF'])
                    ->value('id') ?? 0);
            }
        }

        // 1. Caché SSD local (o by_hash)
        if ($indiceId > 0) {
            $pathCache = $cache->existeEnCache($indiceId)
                ? $cache->rutaArchivo($indiceId)
                : $cache->vincularDesdeHash($indiceId, $hash ?: null);

            if ($pathCache && is_file($pathCache)) {
                return ['path' => $pathCache, 'origen' => 'cache-ssd'];
            }
        }

        if ($soloCache) {
            return null;
        }

        // 2. Ruta directa local / SMB / VPN_PDF_ROOT
        if ($rutaOrigen !== '' && !str_starts_with($rutaOrigen, 'stellum:')) {
            $accesible = true;
            if (preg_match('/^\\\\\\\\([^\\\\]+)\\\\/', $rutaOrigen, $m)) {
                $host = $m[1];
                $accesible = (bool) Cache::remember('smb_reachable_' . md5($host), 60, function () use ($host) {
                    $fp = @fsockopen($host, 445, $errno, $errstr, 0.15);
                    if ($fp) {
                        @fclose($fp);
                        return true;
                    }
                    return false;
                });
            }
            if ($accesible && @is_file($rutaOrigen) && @filesize($rutaOrigen) > 100) {
                return ['path' => $rutaOrigen, 'origen' => 'vpn-local'];
            }
        }

        // 3. Descargar desde Stellum al caché SSD
        if ($indiceId > 0) {
            $res = $cache->asegurarEnCache($indiceId, 120);
            if (!empty($res['ok']) && !empty($res['path']) && is_file($res['path'])) {
                return ['path' => $res['path'], 'origen' => 'stellum-cache'];
            }
        }

        return null;
    }
}
