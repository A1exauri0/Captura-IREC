<?php

namespace App\Services;

use App\Models\Delegaciones;
use App\Models\IndiceArchivoPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class IndicePdfLocalService
{
    private static ?bool $tablaExisteCache = null;

    private static ?bool $colParaTrabajarCache = null;

    /**
     * Indica si el modo de índice local está habilitado en configuración y la tabla existe.
     */
    public function estaActivo(): bool
    {
        if (!config('services.stellum_bridge.indice_local_activo', false)) {
            return false;
        }

        if (self::$tablaExisteCache === null) {
            self::$tablaExisteCache = Schema::hasTable('indice_archivos_pdfs');
        }

        return self::$tablaExisteCache;
    }

    /**
     * Indica si la columna para_trabajar existe en indice_archivos_pdfs.
     */
    public function tieneColumnaParaTrabajar(): bool
    {
        if (self::$colParaTrabajarCache === null) {
            self::$colParaTrabajarCache = Schema::hasTable('indice_archivos_pdfs')
                && Schema::hasColumn('indice_archivos_pdfs', 'para_trabajar');
        }

        return self::$colParaTrabajarCache;
    }

    /**
     * Reinicia el caché estático de esquema (útil en pruebas automatizadas).
     */
    public static function resetSchemaCache(): void
    {
        self::$tablaExisteCache = null;
        self::$colParaTrabajarCache = null;
    }

    /**
     * Regla compartida para detectar posibles boletas de inscripción mal nombradas ("N-").
     */
    public function esBoletaN(string $nombreSinExt): bool
    {
        return (bool) preg_match('/(?:^|_)N-/i', $nombreSinExt);
    }

    /**
     * Construye exactamente las mismas fases de búsqueda prioritarias para captura y precarga de caché SSD:
     * 1) Si hay delegación asignada al usuario, primero su prefijo numérico y luego su nombre.
     * 2) Si no hay filtro, SIEMPRE primero todo Tuxtla Gutiérrez (clave 01_), luego asignaciones activas (en caché) y al final el resto.
     */
    public function construirFases(?Delegaciones $delFiltro = null, bool $incluirAsignacionesActivas = false): array
    {
        if ($delFiltro) {
            $claveDel = str_pad((string) ($delFiltro->clave ?? $delFiltro->id), 2, '0', STR_PAD_LEFT);
            return [
                ['clave_delegacion' => $claveDel, 'delegacion' => null, 'es_tuxtla' => ($claveDel === '01')],
                ['clave_delegacion' => null, 'delegacion' => $delFiltro->nombre, 'es_tuxtla' => ($claveDel === '01'), 'clave_requerida' => $claveDel],
            ];
        }

        $fases = [
            ['clave_delegacion' => '01', 'delegacion' => null, 'es_tuxtla' => true, 'clave_requerida' => '01'],
            ['clave_delegacion' => null, 'delegacion' => 'Tuxtla Gutiérrez', 'es_tuxtla' => true, 'clave_requerida' => '01'],
            ['clave_delegacion' => null, 'delegacion' => null, 'es_tuxtla' => false, 'clave_requerida' => null],
        ];

        if ($incluirAsignacionesActivas && Schema::hasTable('asignaciones_captura_usuarios') && Schema::hasTable('delegaciones')) {
            $delIdsAsig = DB::table('asignaciones_captura_usuarios')
                ->where('activo', true)
                ->whereNotNull('delegacion_id')
                ->distinct()
                ->pluck('delegacion_id');

            foreach ($delIdsAsig as $dId) {
                $delObj = DB::table('delegaciones')->where('id', $dId)->first(['id', 'clave', 'nombre']);
                if ($delObj) {
                    $claveDel = str_pad((string) ($delObj->clave ?? $delObj->id), 2, '0', STR_PAD_LEFT);
                    if ($claveDel !== '01') {
                        array_splice($fases, 2, 0, [[
                            'clave_delegacion' => $claveDel,
                            'delegacion'       => null,
                            'es_tuxtla'        => false,
                            'clave_requerida'  => $claveDel,
                        ]]);
                    }
                }
            }
        }

        return $fases;
    }

    /**
     * Consulta base indexada de la cola de PDFs pendientes (trabajado = 0, asignado_a IS NULL).
     * Fijar sin_datos_nombre y anio_nombre = MAX(anio_nombre) permite a MySQL 8 usar
     * idx_cola_delegacion / idx_cola_general en orden exacto (anio_nombre DESC, id ASC) sin filesort,
     * coincidiendo 1 a 1 con el orden de los archivos ya cacheados en el SSD.
     */
    public function consultaCola(string $tipo, array $fase, int $sinDatos = 0, array $excluirIds = [], ?int $anioFijo = null, ?bool $soloCacheados = null)
    {
        $query = IndiceArchivoPdf::query()
            ->when($this->tieneColumnaParaTrabajar(), fn ($q) => $q->where('para_trabajar', 1))
            ->where('trabajado', 0)
            ->whereNull('asignado_a')
            ->where('tipo', $tipo)
            ->where('sin_datos_nombre', $sinDatos);

        if ($soloCacheados === true) {
            $query->where('cacheado', 1);
        }

        if (!empty($fase['clave_delegacion'])) {
            $query->where('clave_delegacion', $fase['clave_delegacion']);
        } elseif (!empty($fase['delegacion'])) {
            $query->where('delegacion', $fase['delegacion']);
        }

        if ($anioFijo !== null) {
            $query->where('anio_nombre', $anioFijo);
        }

        if (!empty($excluirIds)) {
            $query->whereNotIn('id', $excluirIds);
        }

        return $query->orderBy('id', 'asc');
    }

    /**
     * Obtiene en O(1) ("Select tables optimized away") el año máximo pendiente para una fase y sin_datos_nombre.
     */
    private function obtenerAnioMaximoPendiente(string $tipo, array $fase, int $sinDatos, ?int $menorQueAnio = null, ?bool $soloCacheados = null): ?int
    {
        $q = IndiceArchivoPdf::query()
            ->when($this->tieneColumnaParaTrabajar(), fn ($qb) => $qb->where('para_trabajar', 1))
            ->where('trabajado', 0)
            ->whereNull('asignado_a')
            ->where('tipo', $tipo)
            ->where('sin_datos_nombre', $sinDatos);

        if ($soloCacheados === true) {
            $q->where('cacheado', 1);
        } elseif ($soloCacheados === false) {
            $q->where('cacheado', 0);
        }

        if (!empty($fase['clave_delegacion'])) {
            $q->where('clave_delegacion', $fase['clave_delegacion']);
        } elseif (!empty($fase['delegacion'])) {
            $q->where('delegacion', $fase['delegacion']);
        }

        if ($menorQueAnio !== null) {
            $q->where('anio_nombre', '<', $menorQueAnio);
        }

        $max = $q->max('anio_nombre');
        return $max !== null ? (int) $max : null;
    }

    /**
     * Reserva de forma atómica el siguiente PDF libre (y todos sus hermanos libres con el mismo hash)
     * para un usuario usando FOR UPDATE SKIP LOCKED + UPDATE condicional, evitando duplicados entre usuarios.
     *
     * @return array{principal: IndiceArchivoPdf, grupo: Collection<int, IndiceArchivoPdf>, fase: array, auto_inconsistencias: int}|null
     */
    public function reservarSiguiente(
        int $userId,
        string $tipo = 'sellos',
        ?Delegaciones $delFiltro = null,
        ?callable $onBoletaN = null,
        array $excluirIds = []
    ): ?array {
        $fases = $this->construirFases($delFiltro, false);
        $autoInconsistencias = 0;

        // Evitar asignar PDFs que el daemon está descargando en este instante (esperar a que terminen y queden cacheado=1)
        try {
            $enDescarga = app(PdfCacheService::class)->idsEnDescarga();
            if (!empty($enDescarga)) {
                $excluirIds = array_values(array_unique(array_merge($excluirIds, $enDescarga)));
            }
        } catch (\Throwable $e) {
            // Si no se puede leer el directorio de caché, continuar sin bloquear asignación
        }

        $tieneColCacheado = Schema::hasColumn('indice_archivos_pdfs', 'cacheado');
        // Priorizar siempre primero los PDFs que ya están cacheados en SSD (apertura instantánea) dentro de cada fase
        $pasadasCache = $tieneColCacheado ? [true, false] : [false];

        foreach ($fases as $fase) {
            $claveReq = $fase['clave_requerida'] ?? null;

            foreach ($pasadasCache as $soloCacheados) {
            foreach ([0, 1] as $sinDatos) {
                $anioActual = $this->obtenerAnioMaximoPendiente($tipo, $fase, $sinDatos, null, $soloCacheados ?: null);

                while ($anioActual !== null) {
                    $intentos = 0;
                    $maxIntentos = 60;
                    $agotadoAnio = false;

                    while ($intentos < $maxIntentos) {
                        $intentos++;

                        try {
                            $tieneParaTrabajar = $this->tieneColumnaParaTrabajar();
                            $esSqlite = DB::getDriverName() === 'sqlite';

                            $resultado = DB::transaction(function () use ($userId, $tipo, $fase, $sinDatos, $anioActual, $soloCacheados, &$excluirIds, $claveReq, $tieneParaTrabajar, $esSqlite) {
                                $qCand = $this->consultaCola($tipo, $fase, $sinDatos, $excluirIds, $anioActual, $soloCacheados ?: null);
                                if (!$esSqlite) {
                                    $qCand->lock('FOR UPDATE SKIP LOCKED');
                                }
                                $candidato = $qCand->first();

                                if (!$candidato) {
                                    return ['estado' => 'sin_datos'];
                                }

                                $nombreSinExt = preg_replace('/\.pdf$/i', '', (string) $candidato->nombre);

                                // Filtro estricto de prefijo en fases con delegación por nombre
                                if ($claveReq !== null && !preg_match('/^' . preg_quote($claveReq, '/') . '[_-]/', $nombreSinExt)) {
                                    $excluirIds[] = $candidato->id;
                                    return ['estado' => 'reintentar'];
                                }

                                // Auto-inconsistencia "N-" (posible boleta): marcar trabajado y seguir al siguiente
                                if ($this->esBoletaN($nombreSinExt)) {
                                    IndiceArchivoPdf::where('id', $candidato->id)
                                        ->where('trabajado', 0)
                                        ->update([
                                            'trabajado'     => 1,
                                            'trabajado_en'  => now(),
                                            'trabajado_por' => $userId,
                                            'asignado_a'    => null,
                                            'asignado_en'   => null,
                                        ]);
                                    return ['estado' => 'boleta_n', 'pdf' => $candidato];
                                }

                                // Determinar el grupo completo (principal + hermanos libres con el mismo hash)
                                $hashPdf = trim((string) ($candidato->hash ?? ''));
                                if ($hashPdf !== '') {
                                    $qHermanos = IndiceArchivoPdf::where('hash', $hashPdf)
                                        ->where('tipo', $tipo)
                                        ->where('trabajado', 0);
                                    if (!$esSqlite) {
                                        $qHermanos->lockForUpdate();
                                    }
                                    $hermanos = $qHermanos->get();

                                    // Si algún hermano está marcado como para_trabajar = 0, omitir todo el grupo
                                    if ($tieneParaTrabajar && $hermanos->contains(fn (IndiceArchivoPdf $h) => !$h->para_trabajar)) {
                                        foreach ($hermanos as $h) {
                                            $excluirIds[] = $h->id;
                                        }
                                        return ['estado' => 'reintentar'];
                                    }

                                    // Si algún hermano ya está asignado a otro usuario, omitir este grupo por ahora
                                    $algunoOcupado = $hermanos->contains(fn (IndiceArchivoPdf $h) => $h->asignado_a !== null && (int) $h->asignado_a !== $userId);
                                    if ($algunoOcupado) {
                                        foreach ($hermanos as $h) {
                                            $excluirIds[] = $h->id;
                                        }
                                        return ['estado' => 'reintentar'];
                                    }

                                    $idsGrupo = $hermanos->pluck('id')->all();
                                } else {
                                    $idsGrupo = [$candidato->id];
                                }

                                $ahora = now();
                                $afectados = IndiceArchivoPdf::whereIn('id', $idsGrupo)
                                    ->when($tieneParaTrabajar, fn ($q) => $q->where('para_trabajar', 1))
                                    ->where('trabajado', 0)
                                    ->where(function ($q) use ($userId) {
                                        $q->whereNull('asignado_a')
                                          ->orWhere('asignado_a', $userId);
                                    })
                                    ->update([
                                        'asignado_a'  => $userId,
                                        'asignado_en' => $ahora,
                                    ]);

                                if ($afectados !== count($idsGrupo)) {
                                    // Colisión concurrente: revertir reserva parcial y probar con el siguiente
                                    throw new \RuntimeException('GRUPO_OCUPADO_CONCURRENTE');
                                }

                                $grupoFinal = IndiceArchivoPdf::whereIn('id', $idsGrupo)
                                    ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$candidato->id])
                                    ->orderBy('id', 'asc')
                                    ->get();

                                return [
                                    'estado'    => 'ok',
                                    'principal' => $candidato,
                                    'grupo'     => $grupoFinal,
                                ];
                            });
                        } catch (\RuntimeException $e) {
                            if ($e->getMessage() === 'GRUPO_OCUPADO_CONCURRENTE') {
                                continue;
                            }
                            throw $e;
                        }

                        if (($resultado['estado'] ?? '') === 'sin_datos') {
                            $agotadoAnio = true;
                            break;
                        }

                        if (($resultado['estado'] ?? '') === 'boleta_n') {
                            $autoInconsistencias++;
                            if ($onBoletaN !== null && !empty($resultado['pdf'])) {
                                $onBoletaN($resultado['pdf']);
                            }
                            continue;
                        }

                        if (($resultado['estado'] ?? '') === 'ok') {
                            return [
                                'principal'            => $resultado['principal'],
                                'grupo'                => $resultado['grupo'],
                                'fase'                 => $fase,
                                'auto_inconsistencias' => $autoInconsistencias,
                            ];
                        }
                    }

                    if ($agotadoAnio || $intentos >= $maxIntentos) {
                        $anioActual = $this->obtenerAnioMaximoPendiente($tipo, $fase, $sinDatos, $anioActual, $soloCacheados ?: null);
                    }
                }
            }
            }
        }

        return null;
    }

    /**
     * Lista en solo lectura los próximos PDFs en la misma cola exacta que consumen los capturistas
     * (usado por PdfCacheService y PdfCacheController para precargar en disco SSD en el mismo orden 1 a 1).
     */
    public function proximosEnCola(string $tipo = 'sellos', int $limite = 60, array $hashesYaVistos = [], array $idsYaVistos = [], bool $soloNoCacheados = false): array
    {
        $fases = $this->construirFases(null, true);
        $candidatos = [];
        $hashesMap = $hashesYaVistos;
        $idsMap = $idsYaVistos;
        $filtroCacheado = $soloNoCacheados ? false : null;

        foreach ($fases as $fase) {
            if (count($candidatos) >= $limite) {
                break;
            }
            $claveReq = $fase['clave_requerida'] ?? null;

            foreach ([0, 1] as $sinDatos) {
                $anioActual = $this->obtenerAnioMaximoPendiente($tipo, $fase, $sinDatos, null, $filtroCacheado);

                while ($anioActual !== null && count($candidatos) < $limite) {
                    $faltan = $limite - count($candidatos);
                    $loteLimit = min(400, max($faltan * 3, 120));

                    $rows = $this->consultaCola($tipo, $fase, $sinDatos, [], $anioActual)
                        ->when($soloNoCacheados, fn ($q) => $q->where('cacheado', 0))
                        ->limit($loteLimit)
                        ->get(['id', 'nombre', 'delegacion', 'paginas', 'hash', 'ruta', 'sin_datos_nombre', 'anio_nombre']);

                    foreach ($rows as $row) {
                        $id = (int) $row->id;
                        if (isset($idsMap[$id])) {
                            continue;
                        }

                        $nombreRaw = (string) $row->nombre;
                        $nombreSinExt = preg_replace('/\.pdf$/i', '', $nombreRaw);

                        if ($claveReq !== null && !preg_match('/^' . preg_quote($claveReq, '/') . '[_-]/', $nombreSinExt)) {
                            continue;
                        }

                        if ($this->esBoletaN($nombreSinExt)) {
                            continue;
                        }

                        $hashItem = trim((string) ($row->hash ?? ''));
                        $hKey = strtolower($hashItem);
                        if ($hKey !== '' && isset($hashesMap[$hKey])) {
                            continue;
                        }

                        $idsMap[$id] = true;
                        if ($hKey !== '') {
                            $hashesMap[$hKey] = true;
                        }

                        $candidatos[$id] = [
                            'id'         => $id,
                            'nombre'     => $nombreRaw,
                            'delegacion' => $row->delegacion,
                            'paginas'    => (int) ($row->paginas ?? 0),
                            'hash'       => $hashItem !== '' ? $hashItem : null,
                            'en_captura' => false,
                        ];

                        if (count($candidatos) >= $limite) {
                            break;
                        }
                    }

                    if (count($candidatos) < $limite) {
                        $anioActual = $this->obtenerAnioMaximoPendiente($tipo, $fase, $sinDatos, $anioActual, $filtroCacheado);
                    }
                }
            }
        }

        return $candidatos;
    }

    /**
     * Obtiene todos los registros entregables locales que comparten el mismo hash.
     */
    public function hermanosPorHash(string $hash, ?string $tipo = null, bool $soloNoTrabajados = false): Collection
    {
        $h = trim($hash);
        if ($h === '') {
            return collect();
        }

        $q = IndiceArchivoPdf::where('hash', $h);
        if (!empty($tipo)) {
            $q->where('tipo', $tipo);
        }
        if ($soloNoTrabajados) {
            $q->where('trabajado', 0);
        }

        return $q->orderBy('id', 'asc')->get();
    }

    /**
     * Verifica en el índice local si ya existe un archivo entregable con ese nombre (con o sin .pdf).
     */
    public function existeNombre(string $nombreArchivo, ?string $tipo = null, ?int $excluirId = null): array
    {
        $nombre = trim($nombreArchivo);
        if ($nombre === '') {
            return ['ok' => true, 'existe' => false, 'coincidencia' => null];
        }

        $sinExt = preg_replace('/\.pdf$/i', '', $nombre);
        $query = IndiceArchivoPdf::query()
            ->select(['id', 'hash', 'delegacion', 'paginas', 'ruta', 'nombre', 'tipo', 'clasificacion'])
            ->whereIn('nombre', [$sinExt, $sinExt . '.pdf', $sinExt . '.PDF']);

        if (!empty($tipo)) {
            $query->where('tipo', $tipo);
        }
        if (!empty($excluirId)) {
            $query->where('id', '!=', $excluirId);
        }

        $coincidencia = $query->first();

        return [
            'ok'           => true,
            'existe'       => $coincidencia !== null,
            'coincidencia' => $coincidencia ? $coincidencia->toArray() : null,
        ];
    }

    /**
     * Encuentra un grupo de 2 o más PDFs no trabajados que compartan exactamente el mismo hash.
     */
    public function grupoMismoHash(string $tipo = 'sellos', array $excluirHashes = []): array
    {
        $tieneParaTrabajar = $this->tieneColumnaParaTrabajar();

        $q = DB::table('indice_archivos_pdfs')
            ->select('hash', DB::raw('COUNT(*) as total'))
            ->when($tieneParaTrabajar, fn ($qb) => $qb->where('para_trabajar', 1))
            ->where('trabajado', 0)
            ->whereNull('asignado_a')
            ->whereNotNull('hash')
            ->where('hash', '!=', '');

        if (!empty($tipo)) {
            $q->where('tipo', $tipo);
        }
        if (!empty($excluirHashes)) {
            $q->whereNotIn('hash', array_slice($excluirHashes, 0, 100));
        }

        $grupo = $q->groupBy('hash')
            ->havingRaw('COUNT(*) >= 2')
            ->orderByRaw('MIN(id) ASC')
            ->first();

        if (!$grupo) {
            return [
                'ok'    => false,
                'error' => 'No se encontraron más grupos de PDFs entregables con el mismo hash.',
                'items' => [],
            ];
        }

        $items = IndiceArchivoPdf::where('hash', $grupo->hash)
            ->when($tieneParaTrabajar, fn ($qb) => $qb->where('para_trabajar', 1))
            ->where('trabajado', 0)
            ->when(!empty($tipo), fn ($qb) => $qb->where('tipo', $tipo))
            ->orderBy('id', 'asc')
            ->limit(25)
            ->get();

        return [
            'ok'    => true,
            'hash'  => $grupo->hash,
            'count' => $items->count(),
            'items' => $items->toArray(),
        ];
    }

    /**
     * Marca uno o varios PDFs como trabajados y libera su asignación activa.
     */
    public function marcarTrabajado(array|int $ids, ?int $userId = null): int
    {
        $lista = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : [$ids])));
        if (empty($lista) || !Schema::hasTable('indice_archivos_pdfs')) {
            return 0;
        }

        return IndiceArchivoPdf::whereIn('id', $lista)->update([
            'trabajado'     => 1,
            'trabajado_en'  => now(),
            'trabajado_por' => $userId,
            'asignado_a'    => null,
            'asignado_en'   => null,
        ]);
    }

    /**
     * Devuelve uno o varios PDFs a la cola disponible (asignado_a = NULL) sin marcarlos como trabajados.
     */
    public function liberar(array|int $ids): int
    {
        $lista = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : [$ids])));
        if (empty($lista) || !Schema::hasTable('indice_archivos_pdfs')) {
            return 0;
        }

        return IndiceArchivoPdf::whereIn('id', $lista)
            ->where('trabajado', 0)
            ->update([
                'asignado_a'  => null,
                'asignado_en' => null,
            ]);
    }

    /**
     * Libera todos los PDFs asignados actualmente a un usuario (al cerrar sesión o reiniciar cola).
     */
    public function liberarUsuario(int $userId): int
    {
        if ($userId <= 0 || !Schema::hasTable('indice_archivos_pdfs')) {
            return 0;
        }

        return IndiceArchivoPdf::where('asignado_a', $userId)
            ->where('trabajado', 0)
            ->update([
                'asignado_a'  => null,
                'asignado_en' => null,
            ]);
    }

    /**
     * Actualiza el hash local cuando un PDF es rotado físicamente.
     */
    public function actualizarHash(array $ids, string $hashNuevo): int
    {
        $lista = array_values(array_filter(array_map('intval', $ids)));
        if (empty($lista) || trim($hashNuevo) === '' || !Schema::hasTable('indice_archivos_pdfs')) {
            return 0;
        }

        return IndiceArchivoPdf::whereIn('id', $lista)->update([
            'hash'       => trim($hashNuevo),
            'updated_at' => now(),
        ]);
    }

    /**
     * Contadores rápidos del estado del índice local (para paneles de monitoreo).
     */
    public function resumenEstadisticas(string $tipo = 'sellos'): array
    {
        if (!Schema::hasTable('indice_archivos_pdfs')) {
            return ['total' => 0, 'trabajados' => 0, 'asignados' => 0, 'pendientes' => 0, 'descartados' => 0];
        }

        $tieneParaTrabajar = $this->tieneColumnaParaTrabajar();

        $selectSql = $tieneParaTrabajar
            ? '
                COUNT(*) as total,
                SUM(CASE WHEN trabajado = 1 THEN 1 ELSE 0 END) as trabajados,
                SUM(CASE WHEN trabajado = 0 AND asignado_a IS NOT NULL THEN 1 ELSE 0 END) as asignados,
                SUM(CASE WHEN para_trabajar = 1 AND trabajado = 0 AND asignado_a IS NULL THEN 1 ELSE 0 END) as pendientes,
                SUM(CASE WHEN para_trabajar = 0 THEN 1 ELSE 0 END) as descartados
            '
            : '
                COUNT(*) as total,
                SUM(CASE WHEN trabajado = 1 THEN 1 ELSE 0 END) as trabajados,
                SUM(CASE WHEN trabajado = 0 AND asignado_a IS NOT NULL THEN 1 ELSE 0 END) as asignados,
                SUM(CASE WHEN trabajado = 0 AND asignado_a IS NULL THEN 1 ELSE 0 END) as pendientes,
                0 as descartados
            ';

        $row = DB::table('indice_archivos_pdfs')
            ->where('tipo', $tipo)
            ->selectRaw($selectSql)
            ->first();

        return [
            'total'       => (int) ($row->total ?? 0),
            'trabajados'  => (int) ($row->trabajados ?? 0),
            'asignados'   => (int) ($row->asignados ?? 0),
            'pendientes'  => (int) ($row->pendientes ?? 0),
            'descartados' => (int) ($row->descartados ?? 0),
        ];
    }
}
