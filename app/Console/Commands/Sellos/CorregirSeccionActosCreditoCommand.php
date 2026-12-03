<?php

namespace App\Console\Commands\Sellos;

use App\Services\RutaPropuestaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CorregirSeccionActosCreditoCommand extends Command
{
    protected $signature = 'sellos:corregir-seccion-02
                            {--dry-run : Solo mostrar los registros afectados sin modificar la base de datos}';

    protected $description = 'Corrige a sección 02 todos los registros ya capturados en auditoria_sellos que contengan ACTOS_Y_CONTRATOS o CREDITO_AGRICOLA.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $filas = DB::table('auditoria_sellos')
            ->where(function ($q) {
                $q->where('archivo_nuevo', 'like', '%ACTOS_Y_CONTRATOS%')
                  ->orWhere('archivo_nuevo', 'like', '%CREDITO_AGRICOLA%')
                  ->orWhere('archivo_original', 'like', '%ACTOS_Y_CONTRATOS%')
                  ->orWhere('archivo_original', 'like', '%CREDITO_AGRICOLA%');
            })
            ->whereNotIn('accion', ['rotar_pagina', 'eliminar', 'mover_libros', 'inconsistencia'])
            ->orderBy('id')
            ->get([
                'id',
                'archivo_original',
                'archivo_nuevo',
                'accion',
                'ruta_origen',
                'ruta_propuesta',
                'delegacion_id',
                'tipo_sello',
                'lote',
                'directorio',
                'detalles',
            ]);

        $actualizados = 0;
        $yaCorrectos = 0;

        foreach ($filas as $row) {
            $actual = trim((string) ($row->archivo_nuevo ?: $row->archivo_original));
            if ($actual === '') {
                continue;
            }
            $limpio = preg_replace('/\.pdf$/i', '', $actual);
            $partes = explode('_', str_replace('-', '_', $limpio));

            if (count($partes) < 9) {
                continue;
            }

            if ($partes[1] === '02') {
                $yaCorrectos++;
                continue;
            }

            $partes[1] = '02';
            $nuevoNombre = implode('_', $partes);

            $origLimpio = preg_replace('/\.pdf$/i', '', trim((string) $row->archivo_original));
            $nuevaAccion = $row->accion;
            if ($row->accion === 'validado' && strcasecmp($origLimpio, $nuevoNombre) !== 0) {
                $nuevaAccion = 'renombrado';
            }

            $nuevaRutaPropuesta = $row->ruta_propuesta;
            if (!empty($row->ruta_origen) || !empty($row->ruta_propuesta)) {
                $nuevaRutaPropuesta = RutaPropuestaService::generar('sellos', [
                    'ruta_origen'      => (string) ($row->ruta_origen ?? ''),
                    'delegacion'       => (string) ($row->directorio ?? 'GENERAL'),
                    'tipo_sello'       => (string) ($row->tipo_sello ?: 'GENERAL'),
                    'lote'             => (string) ($row->lote ?: 'LOTE_GENERAL'),
                    'directorio'       => (string) ($row->directorio ?: 'GENERAL'),
                    'archivo_original' => $origLimpio,
                    'archivo_nuevo'    => $nuevoNombre,
                ], $nuevaAccion);
            }

            $nota = '[Corrección automática: sección ajustada a 02 por ACTOS_Y_CONTRATOS / CREDITO_AGRICOLA]';
            $detActual = trim((string) ($row->detalles ?? ''));
            $nuevoDet = str_contains($detActual, $nota) ? $detActual : trim($detActual . ' ' . $nota);

            $actualizados++;
            $this->line("  [ID {$row->id}] {$limpio}  ==>  {$nuevoNombre} ({$row->accion} -> {$nuevaAccion})");

            if (!$dryRun) {
                DB::table('auditoria_sellos')
                    ->where('id', $row->id)
                    ->update([
                        'archivo_nuevo'  => $nuevoNombre,
                        'accion'         => $nuevaAccion,
                        'ruta_propuesta' => $nuevaRutaPropuesta,
                        'detalles'       => $nuevoDet,
                        'updated_at'     => now(),
                    ]);
            }
        }

        if ($dryRun) {
            $this->info("[DRY-RUN] Revisados: {$filas->count()} | Ya estaban en 02: {$yaCorrectos} | Por corregir: {$actualizados}");
        } else {
            $this->info("Listo. Revisados: {$filas->count()} | Ya estaban en 02: {$yaCorrectos} | Corregidos en BD: {$actualizados}");
        }

        return self::SUCCESS;
    }
}
