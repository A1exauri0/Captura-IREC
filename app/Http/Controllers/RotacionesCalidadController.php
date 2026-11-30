<?php

namespace App\Http\Controllers;

use App\Models\ArchivoSesion;
use App\Models\Delegaciones;
use App\Models\SolicitudRotacion;
use App\Services\PdfCacheService;
use App\Services\StellumBridgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RotacionesCalidadController extends Controller
{
    public function index(Request $request)
    {
        $estado = (string) $request->query('estado', 'pendiente');
        $delegacionId = $request->query('delegacion_id');
        $q = trim((string) $request->query('q', ''));

        $query = SolicitudRotacion::with(['delegacion', 'solicitante', 'procesador'])
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN 0 WHEN estado = 'aplicada' THEN 1 ELSE 2 END")
            ->orderByDesc('id');

        if ($estado !== '' && $estado !== 'todos') {
            $query->where('estado', $estado);
        }
        if ($delegacionId) {
            $query->where('delegacion_id', (int) $delegacionId);
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('archivo_original', 'like', "%{$q}%")
                    ->orWhere('hash_anterior', 'like', "%{$q}%")
                    ->orWhere('hash_nuevo', 'like', "%{$q}%");
            });
        }

        $solicitudes = $query->paginate(30)->withQueryString();

        // Enriquecer cada solicitud con el nombre ya capturado/renombrado (archivo_nuevo) desde auditoria_sellos
        $idsAudBuscar = [];
        $hashesAudBuscar = [];
        foreach ($solicitudes as $solItem) {
            if ($solItem->indice_pdf_id) {
                $idsAudBuscar[] = (int) $solItem->indice_pdf_id;
            }
            if (!empty($solItem->hash_anterior)) {
                $hashesAudBuscar[] = (string) $solItem->hash_anterior;
            }
            if (is_array($solItem->archivos_grupo)) {
                foreach ($solItem->archivos_grupo as $ag) {
                    if (!empty($ag['indice_pdf_id'])) {
                        $idsAudBuscar[] = (int) $ag['indice_pdf_id'];
                    }
                }
            }
        }
        $audPorId = [];
        $audPorHash = [];
        if (!empty($idsAudBuscar) || !empty($hashesAudBuscar)) {
            $rowsAud = DB::table('auditoria_sellos')
                ->where(function ($qAud) use ($idsAudBuscar, $hashesAudBuscar) {
                    if (!empty($idsAudBuscar)) {
                        $qAud->whereIn('indice_pdf_id', array_unique($idsAudBuscar));
                    }
                    if (!empty($hashesAudBuscar)) {
                        $qAud->orWhereIn('hash', array_unique($hashesAudBuscar))
                             ->orWhereIn('hash_anterior', array_unique($hashesAudBuscar));
                    }
                })
                ->where('accion', '!=', 'rotar_pagina')
                ->orderBy('id')
                ->get(['indice_pdf_id', 'archivo_original', 'archivo_nuevo', 'accion', 'hash', 'hash_anterior']);

            foreach ($rowsAud as $ra) {
                if ($ra->indice_pdf_id) {
                    $audPorId[(int) $ra->indice_pdf_id] = $ra;
                }
                if (!empty($ra->hash)) {
                    $audPorHash[$ra->hash][] = $ra;
                }
                if (!empty($ra->hash_anterior) && $ra->hash_anterior !== $ra->hash) {
                    $audPorHash[$ra->hash_anterior][] = $ra;
                }
            }
        }

        // Agrupar páginas pendientes por hash_anterior para mostrar cuántas páginas tiene pendientes el mismo PDF físico
        $pendientesPorHash = SolicitudRotacion::where('estado', 'pendiente')
            ->whereNotNull('hash_anterior')
            ->where('hash_anterior', '!=', '')
            ->get(['id', 'hash_anterior', 'pagina', 'grados'])
            ->groupBy('hash_anterior')
            ->map(fn ($items) => $items->map(fn ($i) => [
                'id'     => $i->id,
                'pagina' => (int) $i->pagina,
                'grados' => (int) $i->grados,
            ])->values()->all())
            ->all();

        $contadores = [
            'pendiente'  => SolicitudRotacion::where('estado', 'pendiente')->count(),
            'aplicada'   => SolicitudRotacion::where('estado', 'aplicada')->count(),
            'descartada' => SolicitudRotacion::where('estado', 'descartada')->count(),
        ];

        $delegaciones = Delegaciones::where('estatus', 1)->orderBy('nombre')->get(['id', 'nombre', 'clave']);

        return view('calidad.rotaciones_pendientes', compact(
            'solicitudes',
            'pendientesPorHash',
            'audPorId',
            'audPorHash',
            'contadores',
            'delegaciones',
            'estado',
            'delegacionId',
            'q'
        ));
    }

    /**
     * Sirve el PDF asociado a una solicitud de rotación para que Calidad lo inspeccione.
     */
    public function verPdf(Request $request, int $id)
    {
        if ($request->hasSession()) {
            $request->session()->save();
        }
        @set_time_limit(180);

        $sol = SolicitudRotacion::findOrFail($id);
        $indiceId = (int) ($sol->indice_pdf_id ?: 0);

        $headers = [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="rotacion_' . $sol->id . '.pdf"',
            'Cache-Control'       => 'private, no-store, max-age=0',
        ];

        // 1. Si ya está en caché SSD (ej. recién rotado o descargado), servirlo directo
        $cache = app(PdfCacheService::class);
        if ($indiceId > 0 && $cache->existeEnCache($indiceId)) {
            return response()->file($cache->rutaArchivo($indiceId), $headers);
        }

        // 2. Ruta directa VPN/UNC o montaje Linux VPN_PDF_ROOT
        $rutaLocal = $this->resolverRutaDirectaServidor($sol->ruta_origen);
        if ($rutaLocal) {
            return response()->file($rutaLocal, $headers);
        }

        // 3. Descargar desde Stellum
        if ($indiceId > 0) {
            $res = $cache->asegurarEnCache($indiceId, 180);
            if (!empty($res['ok']) && !empty($res['path']) && is_file($res['path'])) {
                return response()->file($res['path'], $headers);
            }
        }

        abort(404, 'No se pudo obtener el PDF para revisión.');
    }

    /**
     * Aplica la rotación física a UN solo PDF (procesando en una sola pasada todas las páginas marcadas
     * del mismo hash), reemplaza todas las copias físicas que comparten ese hash y guarda hash_anterior y hash_nuevo.
     */
    public function aplicar(Request $request, int $id)
    {
        $usuario = Auth::user();
        $sol = SolicitudRotacion::findOrFail($id);

        // Recibir lista de rotaciones [{pagina, grados}] o una sola (pagina, grados)
        $rotacionesMap = [];
        $rawRotaciones = $request->input('rotaciones');
        if (is_string($rawRotaciones) && $rawRotaciones !== '') {
            $decoded = json_decode($rawRotaciones, true);
            if (is_array($decoded)) {
                $rawRotaciones = $decoded;
            }
        }
        if (is_array($rawRotaciones) && !empty($rawRotaciones)) {
            foreach ($rawRotaciones as $r) {
                $p = max(1, (int) ($r['pagina'] ?? 0));
                $g = (int) ($r['grados'] ?? 0);
                if ($p > 0 && in_array($g, [90, -90, 180, 270], true)) {
                    $rotacionesMap[$p] = $g;
                }
            }
        }
        if (empty($rotacionesMap)) {
            $p = max(1, (int) ($request->input('pagina') ?: $sol->pagina));
            $g = (int) ($request->input('grados') ?: $sol->grados);
            $rotacionesMap[$p] = $g;
        }

        // Incluir todas las solicitudes pendientes que compartan el mismo hash_anterior si se solicitó aplicar en bloque
        $solicitudesAAplicar = collect([$sol]);
        $hashAnterior = trim((string) ($sol->hash_anterior ?? ''));
        if ($hashAnterior !== '' && $request->boolean('incluir_todas_paginas_hash', true)) {
            $hermanas = SolicitudRotacion::where('estado', 'pendiente')
                ->where('hash_anterior', $hashAnterior)
                ->get();
            if ($hermanas->isNotEmpty()) {
                $solicitudesAAplicar = $hermanas;
                foreach ($hermanas as $h) {
                    if (!isset($rotacionesMap[(int) $h->pagina])) {
                        $rotacionesMap[(int) $h->pagina] = (int) $h->grados;
                    }
                }
            }
        }

        // Reunir todos los indice_pdf_id y rutas físicas del grupo con el mismo hash
        $indiceIdsGrupo = [];
        $rutasLocalesGrupo = [];
        foreach ($solicitudesAAplicar as $sItem) {
            if ($sItem->indice_pdf_id) {
                $indiceIdsGrupo[] = (int) $sItem->indice_pdf_id;
            }
            if (!empty($sItem->ruta_origen)) {
                $rutasLocalesGrupo[] = (string) $sItem->ruta_origen;
            }
            if (is_array($sItem->archivos_grupo)) {
                foreach ($sItem->archivos_grupo as $ag) {
                    if (!empty($ag['indice_pdf_id'])) {
                        $indiceIdsGrupo[] = (int) $ag['indice_pdf_id'];
                    }
                    if (!empty($ag['ruta_origen'])) {
                        $rutasLocalesGrupo[] = (string) $ag['ruta_origen'];
                    }
                }
            }
        }
        $indiceIdsGrupo = array_values(array_unique(array_filter($indiceIdsGrupo)));
        $idPrincipal = $sol->indice_pdf_id ? (int) $sol->indice_pdf_id : ($indiceIdsGrupo[0] ?? null);

        // 1. Resolver archivo fuente físico (PDF subido por VPN del navegador -> caché SSD -> ruta directa VPN -> Stellum)
        $cache = app(PdfCacheService::class);
        $rutaFuente = null;

        if ($request->hasFile('pdf_file') && $request->file('pdf_file')->isValid()) {
            $up = $request->file('pdf_file')->getRealPath();
            if ($up && is_file($up) && @filesize($up) > 100) {
                $rutaFuente = $up;
            }
        }
        if (!$rutaFuente && $idPrincipal && $cache->existeEnCache($idPrincipal)) {
            $rutaFuente = $cache->rutaArchivo($idPrincipal);
        }
        if (!$rutaFuente) {
            foreach ($rutasLocalesGrupo as $rl) {
                $enc = $this->resolverRutaDirectaServidor($rl);
                if ($enc) {
                    $rutaFuente = $enc;
                    break;
                }
            }
        }
        if (!$rutaFuente && $idPrincipal) {
            @set_time_limit(240);
            $resCache = $cache->asegurarEnCache($idPrincipal, 180);
            if (!empty($resCache['ok']) && !empty($resCache['path']) && is_file($resCache['path'])) {
                $rutaFuente = $resCache['path'];
            }
        }

        if (!$rutaFuente || !is_file($rutaFuente)) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'No se pudo obtener el archivo físico del PDF para aplicar la rotación. Conecta la VPN o verifica Stellum.',
            ], 422);
        }

        // Cargar clase RotatableFpdi definida en CapturaController
        require_once app_path('Http/Controllers/CapturaController.php');

        $tempOri = null;
        $tempDest = null;

        try {
            $hashFisicoAntes = (string) @hash_file('sha256', $rutaFuente);
            $hashAnteriorReal = $hashAnterior !== '' ? $hashAnterior : $hashFisicoAntes;

            $tempOri  = tempnam(sys_get_temp_dir(), 'cal_rot_ori_');
            $tempDest = tempnam(sys_get_temp_dir(), 'cal_rot_dst_');
            @copy($rutaFuente, $tempOri);

            $pdf = new RotatableFpdi();
            $cantPaginas = (int) $pdf->setSourceFile($tempOri);

            foreach (array_keys($rotacionesMap) as $pagCheck) {
                if ($pagCheck > $cantPaginas) {
                    return response()->json([
                        'ok'      => false,
                        'mensaje' => "La página {$pagCheck} excede el total de páginas del PDF ({$cantPaginas}).",
                    ], 422);
                }
            }

            // Rotar EN UNA SOLA PASADA únicamente las páginas indicadas
            for ($i = 1; $i <= $cantPaginas; $i++) {
                $tpl   = $pdf->importPage($i);
                $size  = $pdf->getTemplateSize($tpl);
                $wOrig = $size['width'];
                $hOrig = $size['height'];

                if (isset($rotacionesMap[$i])) {
                    $gradosPag = (int) $rotacionesMap[$i];
                    $anguloRot = (($gradosPag % 360) + 360) % 360;
                    $anguloFpdf = (360 - $anguloRot) % 360;

                    if ($anguloRot === 90 || $anguloRot === 270) {
                        $wNueva = $hOrig;
                        $hNueva = $wOrig;
                        $pdf->AddPage($wNueva > $hNueva ? 'L' : 'P', [$wNueva, $hNueva]);
                        $pdf->Rotate($anguloFpdf, $wNueva / 2, $hNueva / 2);
                        $pdf->useTemplate($tpl, ($wNueva - $wOrig) / 2, ($hNueva - $hOrig) / 2, $wOrig, $hOrig);
                        $pdf->Rotate(0);
                    } elseif ($anguloRot === 180) {
                        $pdf->AddPage($wOrig > $hOrig ? 'L' : 'P', [$wOrig, $hOrig]);
                        $pdf->Rotate(180, $wOrig / 2, $hOrig / 2);
                        $pdf->useTemplate($tpl, 0, 0, $wOrig, $hOrig);
                        $pdf->Rotate(0);
                    } else {
                        $pdf->AddPage($wOrig > $hOrig ? 'L' : 'P', [$wOrig, $hOrig]);
                        $pdf->useTemplate($tpl, 0, 0, $wOrig, $hOrig);
                    }
                } else {
                    $pdf->AddPage($wOrig > $hOrig ? 'L' : 'P', [$wOrig, $hOrig]);
                    $pdf->useTemplate($tpl, 0, 0, $wOrig, $hOrig);
                }
            }

            $pdf->Output($tempDest, 'F');
            $binarioRotado = (string) @file_get_contents($tempDest);
            $hashNuevo = (string) @hash_file('sha256', $tempDest);

            // 2. Reemplazar el archivo anterior por el nuevo en Stellum (todos los PDFs con el mismo hash) y actualizar indice_archivos_pdfs.hash
            $archivosReemplazadosStellum = 0;
            $bridge = app(StellumBridgeService::class);
            $respStellum = $bridge->rotarPdfPorHash([
                'hash_anterior'  => $hashAnteriorReal,
                'indice_pdf_ids' => $indiceIdsGrupo,
                'pagina'         => array_key_first($rotacionesMap) ?? 1,
                'grados'         => reset($rotacionesMap) ?: 90,
                'pdf_base64'     => base64_encode($binarioRotado),
            ]);

            if (!empty($respStellum['ok'])) {
                $archivosReemplazadosStellum = (int) ($respStellum['archivos_rotados'] ?? $respStellum['registros_bd'] ?? 0);
                if (!empty($respStellum['ids']) && is_array($respStellum['ids'])) {
                    $indiceIdsGrupo = array_values(array_unique(array_merge(
                        $indiceIdsGrupo,
                        array_map('intval', $respStellum['ids'])
                    )));
                }
            }

            // 3. Reemplazar en caché SSD local para todos los IDs del grupo
            foreach ($indiceIdsGrupo as $idCache) {
                if ($idCache > 0) {
                    $rutaCacheItem = $cache->rutaArchivo($idCache);
                    @copy($tempDest, $rutaCacheItem);
                    @chmod($rutaCacheItem, 0664);
                }
            }

            // 4. Reemplazar también en rutas locales/VPN escribibles si existen en este servidor
            $reemplazadosLocal = 0;
            $escritos = [];
            foreach (array_unique($rutasLocalesGrupo) as $rl) {
                $destLocal = $this->resolverRutaDirectaServidor($rl);
                if ($destLocal && is_writable($destLocal) && !isset($escritos[$destLocal])) {
                    if (@copy($tempDest, $destLocal)) {
                        $escritos[$destLocal] = true;
                        $reemplazadosLocal++;
                    }
                }
            }

            // 5. Guardar hash_anterior y hash_nuevo en solicitudes_rotacion, auditoria_sellos y archivos_sesiones
            $resumenPags = [];
            foreach ($rotacionesMap as $pNum => $gNum) {
                $resumenPags[] = "Pág. {$pNum} (" . ($gNum > 0 ? "+{$gNum}°" : "{$gNum}°") . ")";
            }
            $notaObs = trim((string) $request->input('observaciones', ''));
            $detalleFinal = 'Rotación física aplicada por Calidad: ' . implode(', ', $resumenPags) . " de {$cantPaginas} págs."
                . ($notaObs !== '' ? " Nota: {$notaObs}" : '');

            $ahora = now();
            SolicitudRotacion::whereIn('id', $solicitudesAAplicar->pluck('id'))->update([
                'hash_anterior' => $hashAnteriorReal,
                'hash_nuevo'    => $hashNuevo,
                'total_paginas' => $cantPaginas,
                'estado'        => 'aplicada',
                'procesado_por' => $usuario?->id,
                'procesado_en'  => $ahora,
                'observaciones' => $detalleFinal,
                'updated_at'    => $ahora,
            ]);

            // Actualizar auditoria_sellos para todos los registros del mismo hash / IDs
            if (!empty($indiceIdsGrupo) || $hashAnteriorReal !== '') {
                $rowsAud = DB::table('auditoria_sellos')
                    ->where(function ($q) use ($indiceIdsGrupo, $hashAnteriorReal) {
                        if (!empty($indiceIdsGrupo)) {
                            $q->whereIn('indice_pdf_id', $indiceIdsGrupo);
                        }
                        if ($hashAnteriorReal !== '') {
                            $q->orWhere('hash', $hashAnteriorReal)
                              ->orWhere('hash_anterior', $hashAnteriorReal);
                        }
                    })
                    ->get(['id', 'hash_anterior', 'detalles']);

                foreach ($rowsAud as $ra) {
                    $detPrev = trim((string) ($ra->detalles ?? ''));
                    DB::table('auditoria_sellos')
                        ->where('id', $ra->id)
                        ->update([
                            'hash_anterior' => $ra->hash_anterior ?: $hashAnteriorReal,
                            'hash_nuevo'    => $hashNuevo,
                            'hash'          => $hashNuevo,
                            'detalles'      => trim($detPrev !== '' ? ($detPrev . ' | ' . $detalleFinal) : $detalleFinal),
                            'updated_at'    => $ahora,
                        ]);
                }

                ArchivoSesion::where(function ($q) use ($indiceIdsGrupo, $hashAnteriorReal) {
                        if (!empty($indiceIdsGrupo)) {
                            $q->whereIn('indice_pdf_id', $indiceIdsGrupo);
                        }
                        if ($hashAnteriorReal !== '') {
                            $q->orWhere('hash_pdf', $hashAnteriorReal)
                              ->orWhere('hash_anterior', $hashAnteriorReal);
                        }
                    })
                    ->update([
                        'hash_anterior' => DB::raw("COALESCE(hash_anterior, '" . addslashes($hashAnteriorReal) . "')"),
                        'hash_nuevo'    => $hashNuevo,
                        'hash_pdf'      => $hashNuevo,
                        'paginas'       => $cantPaginas,
                    ]);
            }

            return response()->json([
                'ok'                     => true,
                'hash_anterior'          => $hashAnteriorReal,
                'hash_nuevo'             => $hashNuevo,
                'total_paginas'          => $cantPaginas,
                'paginas_rotadas'        => $resumenPags,
                'archivos_reemplazados'  => max($archivosReemplazadosStellum, $reemplazadosLocal, count($indiceIdsGrupo)),
                'mensaje'                => 'Rotación física aplicada y propagada correctamente a todos los PDFs con el mismo hash.',
            ]);
        } catch (\Throwable $e) {
            \Log::error('Error en RotacionesCalidadController::aplicar: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'ok'      => false,
                'mensaje' => 'Error al rotar el PDF: ' . $e->getMessage(),
            ], 500);
        } finally {
            if ($tempOri && is_file($tempOri)) {
                @unlink($tempOri);
            }
            if ($tempDest && is_file($tempDest)) {
                @unlink($tempDest);
            }
        }
    }

    /**
     * Descarta una solicitud de rotación cuando Calidad determina que no requiere rotación.
     */
    public function descartar(Request $request, int $id)
    {
        $sol = SolicitudRotacion::findOrFail($id);
        $nota = trim((string) $request->input('observaciones', 'Descartada por Calidad (no requiere rotación).'));

        $sol->update([
            'estado'        => 'descartada',
            'procesado_por' => Auth::id(),
            'procesado_en'  => now(),
            'observaciones' => $nota,
        ]);

        return response()->json([
            'ok'      => true,
            'mensaje' => 'Solicitud descartada correctamente.',
        ]);
    }

    private function resolverRutaDirectaServidor(?string $rutaOrigen): ?string
    {
        if (!$rutaOrigen || str_starts_with($rutaOrigen, 'stellum:')) {
            return null;
        }
        $puedeProbarUnc = true;
        if (preg_match('/^\\\\\\\\([^\\\\]+)\\\\/', $rutaOrigen, $m)) {
            $host = $m[1];
            $puedeProbarUnc = (bool) \Illuminate\Support\Facades\Cache::remember('smb_reachable_' . md5($host), 60, function () use ($host) {
                $fp = @fsockopen($host, 445, $errno, $errstr, 0.15);
                if ($fp) {
                    fclose($fp);
                    return true;
                }
                return false;
            });
        }
        if ($puedeProbarUnc && @is_file($rutaOrigen) && @is_readable($rutaOrigen)) {
            return $rutaOrigen;
        }
        $vpnRoot = rtrim((string) env('VPN_PDF_ROOT', ''), '/\\');
        if ($vpnRoot !== '') {
            $rel = preg_replace('#^\\\\\\\\[^\\\\]+\\\\[^\\\\]+\\\\?#', '', $rutaOrigen);
            $cand = $vpnRoot . DIRECTORY_SEPARATOR . str_replace(['\\', '/'], DIRECTORY_SEPARATOR, ltrim((string) $rel, '\\/'));
            if (@is_file($cand) && @is_readable($cand)) {
                return $cand;
            }
        }
        return null;
    }
}
