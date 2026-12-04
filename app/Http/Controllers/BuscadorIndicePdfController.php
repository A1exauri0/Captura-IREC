<?php

namespace App\Http\Controllers;

use App\Models\Delegaciones;
use App\Models\FraccionamientoColonia;
use App\Models\IndiceArchivoPdf;
use App\Services\PdfCacheService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BuscadorIndicePdfController extends Controller
{
    private function normalizarNombreFraccionamiento(string $nombre): string
    {
        $s = mb_strtoupper(trim($nombre), 'UTF-8');
        $s = str_replace(
            ['Á', 'À', 'Ä', 'Â', 'É', 'È', 'Ë', 'Ê', 'Í', 'Ì', 'Ï', 'Î', 'Ó', 'Ò', 'Ö', 'Ô', 'Ú', 'Ù', 'Ü', 'Û'],
            ['A', 'A', 'A', 'A', 'E', 'E', 'E', 'E', 'I', 'I', 'I', 'I', 'O', 'O', 'O', 'O', 'U', 'U', 'U', 'U'],
            $s
        );
        $s = preg_replace('/[^A-Z0-9Ñ]+/u', '_', $s);
        return trim((string) $s, '_');
    }

    /**
     * Buscador rápido sobre la tabla local indice_archivos_pdfs usando únicamente
     * los 9 bloques de captura (con dropdown de delegaciones y catálogo de fraccionamientos).
     */
    public function index(Request $request)
    {
        $bloques = [
            'del'   => strtoupper(trim((string) $request->query('b_del', ''))),
            'sec'   => strtoupper(trim((string) $request->query('b_sec', ''))),
            'lib'   => strtoupper(trim((string) $request->query('b_lib', ''))),
            'tomo'  => strtoupper(str_replace(' ', '_', trim((string) $request->query('b_tomo', '')))),
            'vol'   => strtoupper(trim((string) $request->query('b_vol', ''))),
            'fracc' => strtoupper(str_replace(' ', '_', trim((string) $request->query('b_fracc', '')))),
            'anio'  => trim((string) $request->query('b_anio', '')),
            'inscr' => strtoupper(trim((string) $request->query('b_inscr', ''))),
            'bis'   => strtoupper(trim((string) $request->query('b_bis', ''))),
        ];

        $delegaciones = Cache::remember('buscador_idx_delegaciones_cat', 600, function () {
            if (!Schema::hasTable('delegaciones')) {
                return [];
            }
            return Delegaciones::where('estatus', 1)
                ->orderBy('clave')
                ->get(['id', 'clave', 'nombre'])
                ->map(fn ($d) => [
                    'clave'  => str_pad(trim((string) $d->clave), 2, '0', STR_PAD_LEFT),
                    'nombre' => (string) $d->nombre,
                ])
                ->all();
        });

        $catalogoFraccionamientos = Cache::remember('buscador_idx_fraccionamientos_cat', 600, function () {
            if (!Schema::hasTable('fraccionamientos_y_colonias')) {
                return [];
            }
            $lista = [];
            foreach (FraccionamientoColonia::orderBy('id')->get(['id', 'nombre']) as $rf) {
                $norm = $this->normalizarNombreFraccionamiento((string) $rf->nombre);
                if ($norm !== '') {
                    $lista[] = [
                        'id'     => (int) $rf->id,
                        'nombre' => (string) $rf->nombre,
                        'valor'  => $norm,
                    ];
                }
            }
            return $lista;
        });

        $busquedaEjecutada = count(array_filter($bloques, fn ($v) => $v !== '')) > 0;
        $resultados = null;

        if ($busquedaEjecutada && Schema::hasTable('indice_archivos_pdfs')) {
            $query = IndiceArchivoPdf::query();
            $escapeRegex = static fn (string $s): string => preg_quote($s, '/');

            // Prefijo rápido indexable con LIKE cuando inicia con bloque 1 (Del), 2 (Sec), 3 (Lib)
            if ($bloques['del'] !== '') {
                $delPad = ctype_digit($bloques['del']) ? str_pad($bloques['del'], 2, '0', STR_PAD_LEFT) : $bloques['del'];
                $prefijoLike = $delPad . '_';
                if ($bloques['sec'] !== '') {
                    $secPad = ctype_digit($bloques['sec']) ? str_pad($bloques['sec'], 2, '0', STR_PAD_LEFT) : $bloques['sec'];
                    $prefijoLike .= $secPad . '_';
                    if ($bloques['lib'] !== '') {
                        $libPad = ctype_digit($bloques['lib']) ? str_pad($bloques['lib'], 2, '0', STR_PAD_LEFT) : $bloques['lib'];
                        $prefijoLike .= $libPad . '_';
                    }
                }
                $query->where('nombre', 'like', $prefijoLike . '%');
            }

            // Filtro indexado por año cuando bloque 7 tiene 4 dígitos
            if ($bloques['anio'] !== '' && ctype_digit($bloques['anio']) && strlen($bloques['anio']) === 4) {
                $query->where('anio_nombre', (int) $bloques['anio']);
            }

            // Validaciones posicionales por bloque (los campos vacíos actúan como comodín)
            if ($bloques['del'] !== '') {
                $v = ctype_digit($bloques['del']) ? str_pad($bloques['del'], 2, '0', STR_PAD_LEFT) : $bloques['del'];
                $query->whereRaw('nombre REGEXP ?', ['^' . $escapeRegex($v) . '_']);
            }
            if ($bloques['sec'] !== '') {
                $v = ctype_digit($bloques['sec']) ? str_pad($bloques['sec'], 2, '0', STR_PAD_LEFT) : $bloques['sec'];
                $query->whereRaw('nombre REGEXP ?', ['^[^_]+_' . $escapeRegex($v) . '_']);
            }
            if ($bloques['lib'] !== '') {
                $v = ctype_digit($bloques['lib']) ? str_pad($bloques['lib'], 2, '0', STR_PAD_LEFT) : $bloques['lib'];
                $query->whereRaw('nombre REGEXP ?', ['^[^_]+_[^_]+_' . $escapeRegex($v) . '_']);
            }
            if ($bloques['tomo'] !== '') {
                $v = ctype_digit($bloques['tomo']) ? str_pad($bloques['tomo'], 2, '0', STR_PAD_LEFT) : $bloques['tomo'];
                $query->where('nombre', 'like', '%_' . $v . '%_%');
                $query->whereRaw('nombre REGEXP ?', ['^[^_]+_[^_]+_[^_]+_[^_]*' . $escapeRegex($v)]);
            }
            if ($bloques['vol'] !== '') {
                $v = ctype_digit($bloques['vol']) ? str_pad($bloques['vol'], 2, '0', STR_PAD_LEFT) : $bloques['vol'];
                $query->where('nombre', 'like', '%_' . $v . '_%');
            }
            if ($bloques['fracc'] !== '') {
                $v = ctype_digit($bloques['fracc']) ? str_pad($bloques['fracc'], 2, '0', STR_PAD_LEFT) : $bloques['fracc'];
                $query->where('nombre', 'like', '%_' . $v . '%_%');
            }
            if ($bloques['anio'] !== '') {
                $v = $bloques['anio'];
                $query->whereRaw('nombre REGEXP ?', ['_' . $escapeRegex($v) . '[^_]*_[^_]+_[^_]+(\\.pdf)?$']);
            }
            if ($bloques['inscr'] !== '') {
                $v = $bloques['inscr'];
                if (ctype_digit($v) && strlen($v) < 4) {
                    $vPad = str_pad($v, 4, '0', STR_PAD_LEFT);
                    $query->where(function ($sub) use ($v, $vPad, $escapeRegex) {
                        $sub->whereRaw('nombre REGEXP ?', ['_' . $escapeRegex($vPad) . '_[^_]+(\\.pdf)?$'])
                            ->orWhereRaw('nombre REGEXP ?', ['_' . $escapeRegex($v) . '[^_]*_[^_]+(\\.pdf)?$']);
                    });
                } else {
                    $query->whereRaw('nombre REGEXP ?', ['_' . $escapeRegex($v) . '_[^_]+(\\.pdf)?$']);
                }
            }
            if ($bloques['bis'] !== '') {
                $v = ctype_digit($bloques['bis']) ? str_pad($bloques['bis'], 2, '0', STR_PAD_LEFT) : $bloques['bis'];
                $query->whereRaw('nombre REGEXP ?', ['_' . $escapeRegex($v) . '(\\.pdf)?$']);
            }

            // simplePaginate evita COUNT(*) costoso sobre 1.12M de filas
            $resultados = $query
                ->orderByDesc('anio_nombre')
                ->orderBy('id')
                ->simplePaginate(30)
                ->withQueryString();
        }

        return view('monitoreo.buscador_indice_pdfs', compact(
            'resultados',
            'busquedaEjecutada',
            'delegaciones',
            'catalogoFraccionamientos',
            'bloques'
        ));
    }

    /**
     * Sirve el PDF de un registro de indice_archivos_pdfs y asegura que quede guardado en el caché SSD del servidor:
     * 1) Caché SSD local (o hard-link por hash),
     * 2) Ruta física/VPN directa en servidor -> lo copia al caché SSD y marca cacheado=1,
     * 3) Descarga desde Stellum al caché SSD (asegurarEnCache).
     */
    public function verPdf(Request $request, int $id)
    {
        if ($request->hasSession()) {
            $request->session()->save();
        }
        @set_time_limit(180);

        $reg = IndiceArchivoPdf::findOrFail($id);
        $nombre = trim((string) ($reg->nombre ?: ('pdf_' . $reg->id)));
        if (!str_ends_with(strtolower($nombre), '.pdf')) {
            $nombre .= '.pdf';
        }
        $rutaOrigen = trim((string) ($reg->ruta ?? ''));
        $hash = trim((string) ($reg->hash ?? ''));

        $headers = [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . basename($nombre) . '"',
            'Cache-Control'       => 'private, max-age=300',
        ];

        $cache = app(PdfCacheService::class);

        // 1. Caché SSD local (o hard-link por hash)
        $pathCache = $cache->existeEnCache($reg->id)
            ? $cache->rutaArchivo($reg->id)
            : $cache->vincularDesdeHash($reg->id, $hash ?: null);

        if ($pathCache && is_file($pathCache)) {
            $this->marcarCacheado($reg->id);
            $headers['X-Pdf-Origen'] = 'cache-ssd';
            return $this->responderPdfDesdeCache($reg->id, $pathCache, $headers);
        }

        // 2. Ruta física local / SMB / VPN_PDF_ROOT -> guardar en caché SSD antes de servir
        $rutaLocal = $this->resolverRutaDirectaServidor($rutaOrigen);
        if ($rutaLocal) {
            if ($cache->reemplazarDesdeArchivo($reg->id, $rutaLocal, $hash ?: null)) {
                $this->marcarCacheado($reg->id);
                $pathNuevo = $cache->rutaArchivo($reg->id);
                if (is_file($pathNuevo)) {
                    $headers['X-Pdf-Origen'] = 'vpn-a-cache-ssd';
                    return $this->responderPdfDesdeCache($reg->id, $pathNuevo, $headers);
                }
            }
            $headers['X-Pdf-Origen'] = 'vpn-servidor';
            return response()->file($rutaLocal, $headers);
        }

        // 3. Descargar desde Stellum directamente al caché SSD
        $res = $cache->asegurarEnCache($reg->id, 180);
        if (!empty($res['ok']) && !empty($res['path']) && is_file($res['path'])) {
            $this->marcarCacheado($reg->id);
            $headers['X-Pdf-Origen'] = 'stellum-cache';
            return $this->responderPdfDesdeCache($reg->id, $res['path'], $headers);
        }

        abort(404, 'No se pudo localizar el archivo PDF.');
    }

    private function responderPdfDesdeCache(int $indiceId, string $path, array $headers)
    {
        if (config('services.stellum_bridge.pdf_cache_xaccel', false)) {
            $headers['X-Accel-Redirect'] = '/_internal_pdf_cache/' . $indiceId . '.pdf';
            return response('', 200, $headers);
        }

        return response()->file($path, $headers);
    }

    private function marcarCacheado(int $indiceId): void
    {
        try {
            if (Schema::hasColumn('indice_archivos_pdfs', 'cacheado')) {
                DB::table('indice_archivos_pdfs')
                    ->where('id', $indiceId)
                    ->where('cacheado', '!=', 1)
                    ->update(['cacheado' => 1]);
            }
        } catch (\Throwable $e) {
            // No bloquear entrega del PDF
        }
    }

    private function resolverRutaDirectaServidor(string $rutaOrigen): ?string
    {
        if ($rutaOrigen === '' || str_starts_with($rutaOrigen, 'stellum:')) {
            return null;
        }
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
            return $rutaOrigen;
        }
        $vpnRoot = rtrim((string) env('VPN_PDF_ROOT', ''), '/\\');
        if ($vpnRoot !== '') {
            $rel = preg_replace('#^\\\\\\\\[^\\\\]+\\\\[^\\\\]+\\\\?#', '', $rutaOrigen);
            $cand = $vpnRoot . DIRECTORY_SEPARATOR . str_replace(['\\', '/'], DIRECTORY_SEPARATOR, ltrim((string) $rel, '\\/'));
            if (@is_file($cand) && @filesize($cand) > 100) {
                return $cand;
            }
        }

        return null;
    }
}
