<?php

namespace App\Console\Commands\Pdfs;

use App\Support\ReglasRegresoPdf\ReglasRegresoPdfRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RegresarPdfsCapturaCommand extends Command
{
    protected $signature = 'pdfs:regresar
                            {--regla= : Clave de la regla a aplicar (usa --listar para ver las disponibles)}
                            {--listar : Muestra todas las reglas disponibles}
                            {--dry-run : Muestra la vista previa sin modificar la base de datos}
                            {--conservar-auditoria : Regresa los PDFs en indice_archivos_pdfs/sesiones sin borrar sus registros en auditoria_sellos}
                            {--todas-acciones : Indica a la regla que evalúe también acciones distintas de validado/renombrado}';

    protected $description = 'Comando general para regresar PDFs a captura aplicando una regla modular de app/Support/ReglasRegresoPdf/Reglas/';

    public function handle(ReglasRegresoPdfRegistry $registry): int
    {
        $todas = $registry->todas();
        $claveRegla = trim((string) $this->option('regla'));

        if ($this->option('listar') || $claveRegla === '') {
            $filas = [];
            foreach ($todas as $r) {
                $filas[] = [$r->clave(), $r->descripcion()];
            }
            $this->info('Reglas disponibles para pdfs:regresar:');
            $this->table(['Clave (--regla=)', 'Descripción'], $filas);

            if ($claveRegla === '' && !$this->option('listar')) {
                $this->line('Ejemplo: php artisan pdfs:regresar --regla=auxiliar_sin_fracc --dry-run');
            }
            return self::SUCCESS;
        }

        $regla = $registry->obtener($claveRegla);
        if (!$regla) {
            $this->error("Regla '{$claveRegla}' no encontrada. Ejecuta --listar para ver las reglas disponibles.");
            return self::FAILURE;
        }

        if (!Schema::hasTable('auditoria_sellos')) {
            $this->error('La tabla auditoria_sellos no existe.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $conservarAuditoria = (bool) $this->option('conservar-auditoria');

        $this->info("Regla seleccionada: [{$regla->clave()}] {$regla->descripcion()}");

        $resultado = $regla->obtenerCandidatos([
            'todas_acciones' => (bool) $this->option('todas-acciones'),
        ]);

        $afectados = $resultado['afectados'] ?? [];
        $omitidos = (int) ($resultado['omitidos'] ?? 0);
        $etiquetaOmitidos = (string) ($resultado['etiqueta_omitidos'] ?? 'omitidos');

        if (empty($afectados)) {
            $this->info("No se encontraron registros que cumplan la regla '{$regla->clave()}'. (Omitidos [{$etiquetaOmitidos}]: {$omitidos})");
            return self::SUCCESS;
        }

        $muestra = array_map(fn ($r) => [
            $r->id,
            $r->indice_pdf_id ?? '-',
            $r->accion ?? '-',
            $r->archivo_original ?? '-',
            $r->archivo_nuevo ?? '-',
        ], array_slice($afectados, 0, 20));

        $this->table(['ID Aud', 'indice_pdf_id', 'Acción', 'Archivo Original', 'Archivo Nuevo'], $muestra);

        if ($dryRun) {
            $this->warn('[DRY-RUN] Total que se regresarían a captura: ' . count($afectados) . " | Omitidos ({$etiquetaOmitidos}): {$omitidos}");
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
            $conservarAuditoria,
            &$regresadosIndice,
            &$sesionesBorradas,
            &$auditoriasBorradas
        ) {
            if ($tieneIndiceLocal) {
                $idsLiberar = $indiceIds;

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

            if (!$conservarAuditoria) {
                foreach (array_chunk($audIds, 500) as $chunkAud) {
                    $auditoriasBorradas += DB::table('auditoria_sellos')
                        ->whereIn('id', $chunkAud)
                        ->delete();
                }
            }
        });

        $notaAud = $conservarAuditoria
            ? 'Auditoría conservada (--conservar-auditoria)'
            : "Registros eliminados de auditoria_sellos: {$auditoriasBorradas}";

        $this->info("Listo [{$regla->clave()}]. Regresados en indice_archivos_pdfs: {$regresadosIndice} | Sesiones limpiadas: {$sesionesBorradas} | {$notaAud} | Omitidos ({$etiquetaOmitidos}): {$omitidos}");

        return self::SUCCESS;
    }
}
