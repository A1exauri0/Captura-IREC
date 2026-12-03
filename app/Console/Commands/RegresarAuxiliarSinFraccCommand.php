<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RegresarAuxiliarSinFraccCommand extends Command
{
    protected $signature = 'sellos:regresar-auxiliar-sin-fracc
                            {--dry-run : Muestra los registros que se regresarían a captura sin modificar la base de datos}
                            {--todas-acciones : Incluye también acciones distintas de validado/renombrado}';

    protected $description = 'Regresa a captura los registros de auditoria_sellos cuyo nombre original tiene AUXILIAR en Tomo pero archivo_nuevo quedó sin fraccionamiento (00)';

    public function handle(): int
    {
        if (!Schema::hasTable('auditoria_sellos')) {
            $this->error('La tabla auditoria_sellos no existe.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $todasAcciones = (bool) $this->option('todas-acciones');

        $query = DB::table('auditoria_sellos')
            ->whereRaw("UPPER(COALESCE(archivo_original, '')) LIKE '%\\_AUXILIAR\\_%'")
            ->orderBy('id', 'asc');

        if (!$todasAcciones) {
            $query->whereIn(DB::raw("LOWER(COALESCE(accion, ''))"), ['validado', 'validar', 'renombrado', 'renombrar']);
        }

        $candidatos = $query->get(['id', 'indice_pdf_id', 'accion', 'archivo_original', 'archivo_nuevo']);

        $afectados = [];
        $omitidosConFracc = 0;

        foreach ($candidatos as $row) {
            $orig = trim((string) ($row->archivo_original ?? ''));
            $nuevo = trim((string) ($row->archivo_nuevo ?? ''));

            if (!$this->tieneTomoAuxiliar($orig)) {
                continue;
            }

            // Si archivo_nuevo SÍ tiene fraccionamiento (bloque 6 distinto de 00 / 0 / vacío), no se toca
            if (!$this->sinFraccionamiento($nuevo)) {
                $omitidosConFracc++;
                continue;
            }

            $afectados[] = $row;
        }

        if (empty($afectados)) {
            $this->info("No se encontraron registros con Tomo=AUXILIAR sin fraccionamiento. (Omitidos que sí tienen fraccionamiento: {$omitidosConFracc})");
            return self::SUCCESS;
        }

        $muestra = array_map(fn ($r) => [
            $r->id,
            $r->indice_pdf_id ?? '-',
            $r->accion,
            $r->archivo_original,
            $r->archivo_nuevo,
        ], array_slice($afectados, 0, 20));

        $this->table(['ID Aud', 'indice_pdf_id', 'Acción', 'Archivo Original', 'Archivo Nuevo (sin fracc.)'], $muestra);

        if ($dryRun) {
            $this->warn('[DRY-RUN] Total que se regresarían a captura: ' . count($afectados) . " | Omitidos (sí tienen fraccionamiento): {$omitidosConFracc}");
            return self::SUCCESS;
        }

        $tieneIndiceLocal = Schema::hasTable('indice_archivos_pdfs');
        $tieneSesiones = Schema::hasTable('archivos_sesiones');

        $audIds = [];
        $indiceIds = [];
        $nombresOrig = [];

        foreach ($afectados as $r) {
            $audIds[] = (int) $r->id;
            if (!empty($r->indice_pdf_id)) {
                $indiceIds[] = (int) $r->indice_pdf_id;
            }
            $nom = preg_replace('/\.pdf$/i', '', trim((string) ($r->archivo_original ?? '')));
            if ($nom !== '') {
                $nombresOrig[] = $nom;
            }
        }

        $indiceIds = array_values(array_unique($indiceIds));
        $nombresOrig = array_values(array_unique($nombresOrig));

        $regresadosIndice = 0;
        $sesionesBorradas = 0;
        $auditoriasBorradas = 0;

        DB::transaction(function () use (
            $audIds,
            $indiceIds,
            $nombresOrig,
            $tieneIndiceLocal,
            $tieneSesiones,
            &$regresadosIndice,
            &$sesionesBorradas,
            &$auditoriasBorradas
        ) {
            if ($tieneIndiceLocal) {
                $idsLiberar = $indiceIds;

                // Resolver también los que no tuvieran indice_pdf_id por nombre
                if (!empty($nombresOrig)) {
                    $variantes = [];
                    foreach ($nombresOrig as $n) {
                        $variantes[] = $n;
                        $variantes[] = $n . '.pdf';
                        $variantes[] = $n . '.PDF';
                    }
                    foreach (array_chunk($variantes, 300) as $chunkNom) {
                        $encontrados = DB::table('indice_archivos_pdfs')
                            ->whereIn('nombre', $chunkNom)
                            ->pluck('id')
                            ->map(fn ($v) => (int) $v)
                            ->all();
                        $idsLiberar = array_merge($idsLiberar, $encontrados);
                    }
                    $idsLiberar = array_values(array_unique($idsLiberar));
                }

                foreach (array_chunk($idsLiberar, 500) as $chunkIds) {
                    $regresadosIndice += DB::table('indice_archivos_pdfs')
                        ->whereIn('id', $chunkIds)
                        ->update([
                            'trabajado'     => 0,
                            'trabajado_en'  => null,
                            'trabajado_por' => null,
                            'asignado_a'    => null,
                            'asignado_en'   => null,
                        ]);
                }
            }

            if ($tieneSesiones) {
                foreach (array_chunk($indiceIds, 500) as $chunkIds) {
                    $sesionesBorradas += DB::table('archivos_sesiones')
                        ->whereIn('indice_pdf_id', $chunkIds)
                        ->delete();
                }
                foreach (array_chunk($nombresOrig, 300) as $chunkNom) {
                    $sesionesBorradas += DB::table('archivos_sesiones')
                        ->whereIn('archivo_nombre', $chunkNom)
                        ->delete();
                }
            }

            foreach (array_chunk($audIds, 500) as $chunkAud) {
                $auditoriasBorradas += DB::table('auditoria_sellos')
                    ->whereIn('id', $chunkAud)
                    ->delete();
            }
        });

        $this->info("Listo. Regresados en indice_archivos_pdfs: {$regresadosIndice} | Sesiones limpiadas: {$sesionesBorradas} | Registros eliminados de auditoria_sellos: {$auditoriasBorradas} | Omitidos (sí tenían fraccionamiento): {$omitidosConFracc}");

        return self::SUCCESS;
    }

    /**
     * Verifica si el bloque 4 (Tomo, índice 3) del nombre original es exactamente AUXILIAR.
     */
    private function tieneTomoAuxiliar(string $nombre): bool
    {
        $sinExt = preg_replace('/\.pdf$/i', '', trim($nombre));
        $partes = explode('_', str_replace('-', '_', $sinExt));
        return isset($partes[3]) && strtoupper(trim($partes[3])) === 'AUXILIAR';
    }

    /**
     * Verifica si el bloque 6 (Fraccionamiento) de archivo_nuevo está vacío o es puramente numérico (00, 0, 05, etc.),
     * ya que un fraccionamiento real del catálogo siempre contiene letras.
     * En nombres estándar de 9 bloques (Del_Secc_Libro_Tomo_Vol_Fracc_Anio_Inscr_Bis),
     * los últimos 3 bloques son Anio, Inscr, Bis y el bloque anterior (índice 5..count-4) es Fraccionamiento.
     */
    private function sinFraccionamiento(string $nombreNuevo): bool
    {
        $sinExt = preg_replace('/\.pdf$/i', '', trim($nombreNuevo));
        if ($sinExt === '') {
            return true;
        }
        $partes = explode('_', str_replace('-', '_', $sinExt));
        $n = count($partes);
        if ($n < 9) {
            return true;
        }

        // Bloque 6 (Fraccionamiento) comprende desde índice 5 hasta n - 4 (por si el fraccionamiento tiene varios guiones bajos)
        $fraccSegs = array_slice($partes, 5, $n - 8);
        $fracc = strtoupper(trim(implode('_', $fraccSegs)));

        return $fracc === '' || (bool) preg_match('/^\d+$/', $fracc);
    }
}
