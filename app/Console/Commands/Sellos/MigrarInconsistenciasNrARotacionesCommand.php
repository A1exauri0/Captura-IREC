<?php

namespace App\Console\Commands\Sellos;

use App\Models\SolicitudRotacion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MigrarInconsistenciasNrARotacionesCommand extends Command
{
    protected $signature = 'sellos:migrar-nr-rotaciones
        {--dry-run : Simula la migración sin modificar la base de datos}
        {--resolver-inconsistencia : Marca como resuelta la inconsistencia en auditoria_sellos cuando NR es su única inconsistencia}
        {--grados=90 : Grados por defecto para la solicitud de rotación (90, 180 o 270)}
        {--pagina=1 : Página por defecto para la solicitud de rotación}
        {--limite=0 : Límite máximo de registros a migrar (0 = sin límite)}';

    protected $description = 'Migra inconsistencias NR (NO SE ROTÓ LA HOJA) desde auditoria_sellos hacia solicitudes_rotacion (Rotaciones de Páginas).';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $resolverInc = (bool) $this->option('resolver-inconsistencia');
        $grados = (int) $this->option('grados');
        if (!in_array($grados, [90, 180, 270], true)) {
            $grados = 90;
        }
        $pagina = max(1, (int) $this->option('pagina'));
        $limite = max(0, (int) $this->option('limite'));

        if (!Schema::hasTable('solicitudes_rotacion')) {
            $this->error('La tabla solicitudes_rotacion no existe.');
            return self::FAILURE;
        }

        $usaTablaHija = Schema::hasTable('inconsistencias_sellos');

        $query = DB::table('auditoria_sellos as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('delegaciones as d', 'd.id', '=', 'a.delegacion_id')
            ->select(
                'a.id',
                'a.indice_pdf_id',
                'a.delegacion_id',
                'a.user_id',
                'a.archivo_original',
                'a.archivo_nuevo',
                'a.ruta_origen',
                'a.ruta',
                'a.hash',
                'a.paginas',
                'a.fecha_hora',
                'a.inconsistencia_codigo',
                'a.inconsistencia_estado',
                'a.inconsistencia_comentario',
                'u.name as usuario_nombre',
                'd.nombre as delegacion_nombre'
            )
            ->where(function ($q) use ($usaTablaHija) {
                $q->whereRaw("UPPER(TRIM(COALESCE(a.inconsistencia_codigo, ''))) = 'NR'");
                if ($usaTablaHija) {
                    $q->orWhereExists(function ($sq) {
                        $sq->select(DB::raw(1))
                            ->from('inconsistencias_sellos as isel')
                            ->whereColumn('isel.auditoria_sello_id', 'a.id')
                            ->whereRaw("UPPER(TRIM(COALESCE(isel.codigo, ''))) = 'NR'");
                    });
                }
            })
            ->orderBy('a.id', 'asc');

        $candidatos = $query->get();

        if ($candidatos->isEmpty()) {
            $this->info('No se encontraron registros con inconsistencia NR en auditoria_sellos.');
            return self::SUCCESS;
        }

        // Cargar llaves ya existentes en solicitudes_rotacion (estado != rechazada) para evitar duplicados
        $existentes = DB::table('solicitudes_rotacion')
            ->where('estado', '!=', 'rechazada')
            ->get(['indice_pdf_id', 'hash_anterior', 'archivo_original', 'ruta_origen']);

        $idsExistentes = [];
        $hashesExistentes = [];
        $archivosExistentes = [];

        foreach ($existentes as $ex) {
            if (!empty($ex->indice_pdf_id)) {
                $idsExistentes[(int) $ex->indice_pdf_id] = true;
            }
            $h = strtolower(trim((string) ($ex->hash_anterior ?? '')));
            if ($h !== '') {
                $hashesExistentes[$h] = true;
            }
            $kArch = strtolower(trim((string) ($ex->archivo_original ?? ''))) . '|' . strtolower(trim((string) ($ex->ruta_origen ?? '')));
            if ($kArch !== '|') {
                $archivosExistentes[$kArch] = true;
            }
        }

        // Si existe tabla hija, conocer qué registros tienen OTRAS inconsistencias además de NR
        $otrosCodigosPorAudId = [];
        if ($usaTablaHija && $resolverInc) {
            $audIds = $candidatos->pluck('id')->all();
            $hijas = DB::table('inconsistencias_sellos')
                ->whereIn('auditoria_sello_id', $audIds)
                ->whereRaw("UPPER(TRIM(COALESCE(codigo, ''))) != 'NR'")
                ->select('auditoria_sello_id')
                ->distinct()
                ->pluck('auditoria_sello_id')
                ->all();
            foreach ($hijas as $aid) {
                $otrosCodigosPorAudId[(int) $aid] = true;
            }
        }

        $porMigrar = [];
        $yaExistian = 0;

        foreach ($candidatos as $c) {
            $pid = !empty($c->indice_pdf_id) ? (int) $c->indice_pdf_id : 0;
            $h = strtolower(trim((string) ($c->hash ?? '')));
            $rutaOrig = trim((string) ($c->ruta_origen ?: $c->ruta ?: ''));
            $archOrig = trim((string) ($c->archivo_original ?? ''));
            $kArch = strtolower($archOrig) . '|' . strtolower($rutaOrig);

            $duplicado = ($pid > 0 && isset($idsExistentes[$pid]))
                || ($h !== '' && isset($hashesExistentes[$h]))
                || ($kArch !== '|' && isset($archivosExistentes[$kArch]));

            if ($duplicado) {
                $yaExistian++;
                continue;
            }

            // Marcar para evitar duplicados dentro del mismo lote
            if ($pid > 0) {
                $idsExistentes[$pid] = true;
            }
            if ($h !== '') {
                $hashesExistentes[$h] = true;
            }
            if ($kArch !== '|') {
                $archivosExistentes[$kArch] = true;
            }

            $porMigrar[] = $c;
            if ($limite > 0 && count($porMigrar) >= $limite) {
                break;
            }
        }

        $this->line('');
        $this->info($dryRun ? '=== MODO DRY-RUN (NO SE MODIFICARÁ LA BD) ===' : '=== EJECUTANDO MIGRACIÓN NR -> SOLICITUDES DE ROTACIÓN ===');
        $this->table(
            ['Métrica', 'Cantidad'],
            [
                ['Total encontrados con NR', $candidatos->count()],
                ['Ya existían en solicitudes_rotacion (omitidos)', $yaExistian],
                ['Nuevos a migrar a solicitudes_rotacion', count($porMigrar)],
                ['Página / Grados por defecto', "Pág. {$pagina} / {$grados}°"],
                ['Marcar inconsistencia resuelta (si solo NR)', $resolverInc ? 'Sí' : 'No'],
            ]
        );

        if (empty($porMigrar)) {
            $this->info('No hay registros nuevos por migrar.');
            return self::SUCCESS;
        }

        $muestra = array_slice($porMigrar, 0, 15);
        $this->table(
            ['Aud ID', 'PDF ID', 'Delegación', 'Archivo Original', 'Págs', 'Capturista', 'Fecha'],
            array_map(fn ($r) => [
                $r->id,
                $r->indice_pdf_id ?: '-',
                $r->delegacion_nombre ?: '-',
                mb_strimwidth((string) $r->archivo_original, 0, 45, '...'),
                (int) ($r->paginas ?: 1),
                $r->usuario_nombre ?: '-',
                $r->fecha_hora ?: '-',
            ], $muestra)
        );
        if (count($porMigrar) > 15) {
            $this->line('... y ' . (count($porMigrar) - 15) . ' registro(s) más.');
        }

        if ($dryRun) {
            $this->warn('Dry-run finalizado. Ejecuta el comando sin --dry-run para aplicar la migración.');
            return self::SUCCESS;
        }

        $insertados = 0;
        $resueltos = 0;

        DB::transaction(function () use ($porMigrar, $pagina, $grados, $resolverInc, $otrosCodigosPorAudId, &$insertados, &$resueltos) {
            foreach ($porMigrar as $r) {
                $rutaOrig = trim((string) ($r->ruta_origen ?: $r->ruta ?: ''));
                $totalPags = max(1, (int) ($r->paginas ?: 1));
                $obs = "Migrado desde inconsistencia NR (auditoria_sellos #{$r->id})";
                if (!empty($r->inconsistencia_comentario)) {
                    $obs .= ' | ' . trim((string) $r->inconsistencia_comentario);
                }

                SolicitudRotacion::create([
                    'indice_pdf_id'    => $r->indice_pdf_id ?: null,
                    'delegacion_id'    => $r->delegacion_id ?: null,
                    'archivo_original' => $r->archivo_original ?: ($r->archivo_nuevo ?: 'sin_nombre.pdf'),
                    'ruta_origen'      => $rutaOrig,
                    'hash_anterior'    => $r->hash ?: null,
                    'hash_nuevo'       => null,
                    'pagina'           => min($pagina, $totalPags),
                    'grados'           => $grados,
                    'total_paginas'    => $totalPags,
                    'total_pdfs_grupo' => 1,
                    'archivos_grupo'   => null,
                    'estado'           => 'pendiente',
                    'solicitado_por'   => $r->user_id ?: null,
                    'observaciones'    => mb_substr($obs, 0, 500),
                ]);
                $insertados++;

                if ($resolverInc && !isset($otrosCodigosPorAudId[(int) $r->id])) {
                    DB::table('auditoria_sellos')
                        ->where('id', $r->id)
                        ->update([
                            'inconsistencia_estado' => 'resuelta',
                            'updated_at'            => now(),
                        ]);
                    $resueltos++;
                }
            }
        });

        $this->info("Migración completada: {$insertados} solicitud(es) creadas en solicitudes_rotacion.");
        if ($resolverInc) {
            $this->info("Inconsistencias marcadas como resueltas (solo NR): {$resueltos}.");
        }

        return self::SUCCESS;
    }
}
