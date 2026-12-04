<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Models\Anio;
use App\Models\ArchivoMuestreo;
use App\Models\ArchivoSesion;
use App\Models\ControlMuestreo;
use App\Models\Delegaciones;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Municipios;
use App\Models\Localidades;
use App\Models\AsignacionCapturaUsuario;
use App\Models\CatalogoInconsistencia;
use App\Models\FraccionamientoColonia;
use App\Models\InconsistenciasSellos;
use App\Models\SolicitudRotacion;
use App\Services\IndicePdfLocalService;
use App\Services\PdfCacheService;
use App\Services\PdfService;
use App\Services\RutaPropuestaService;
use App\Services\StellumBridgeService;
use App\Events\LoteActualizadoEvent;
use App\Events\InconsistenciaReportadaEvent;

class CapturaController extends Controller
{
    /**
     * Normaliza un nombre del catálogo fraccionamientos_y_colonias para uso en nombres de archivo de Sellos:
     * mayúsculas sin acentos (conservando Ñ), espacios y caracteres especiales convertidos a guion bajo único.
     */
    private function normalizarNombreFraccionamiento(string $nombre): string
    {
        $s = mb_strtoupper(trim($nombre), 'UTF-8');
        $s = str_replace(
            ['Á', 'À', 'Ä', 'Â', 'É', 'È', 'Ë', 'Ê', 'Í', 'Ì', 'Ï', 'Î', 'Ó', 'Ò', 'Ö', 'Ô', 'Ú', 'Ù', 'Ü', 'Û'],
            ['A', 'A', 'A', 'A', 'E', 'E', 'E', 'E', 'I', 'I', 'I', 'I', 'O', 'O', 'O', 'O', 'U', 'U', 'U', 'U'],
            $s
        );
        // Eliminar caracteres no permitidos en nombre de archivo (comillas, asteriscos, etc.) y convertir espacios/separadores en _
        $s = preg_replace('/[^A-Z0-9Ñ]+/u', '_', $s);
        $s = trim((string) $s, '_');
        return $s;
    }

    /**
     * Descompone un nombre de archivo de Sellos en sus 9 segmentos lógicos:
     * [0:Del, 1:Secc, 2:Libro, 3:Tomo, 4:Vol, 5:Fracc, 6:Anio, 7:Inscr, 8:Bis]
     * soportando guiones bajos internos en Tomo y Fraccionamiento.
     */
    private function extraerSegmentosNombreSellos(string $nombre): ?array
    {
        $limpio = preg_replace('/\.pdf$/i', '', trim($nombre));
        $limpio = str_replace('-', '_', (string) $limpio);
        if ($limpio === '') {
            return null;
        }
        $partes = explode('_', $limpio);
        $total = count($partes);
        if ($total === 9) {
            return $partes;
        }
        if ($total > 9) {
            $del   = $partes[0];
            $secc  = $partes[1];
            $libro = $partes[2];
            $bis   = $partes[$total - 1];
            $inscr = $partes[$total - 2];
            $anio  = $partes[$total - 3];

            $idxVol = 4;
            for ($i = 4; $i <= $total - 5; $i++) {
                if (preg_match('/^\d{2,3}$/', $partes[$i])) {
                    $idxVol = $i;
                    break;
                }
            }

            $tomo  = implode('_', array_slice($partes, 3, $idxVol - 3));
            $vol   = $partes[$idxVol] ?? '00';
            $fracc = implode('_', array_slice($partes, $idxVol + 1, ($total - 3) - ($idxVol + 1)));

            return [$del, $secc, $libro, $tomo, $vol, $fracc, $anio, $inscr, $bis];
        }

        return null;
    }

    /**
     * Verifica en <= 150 ms (con caché de 60 s) si un host SMB UNC (ej. \\172.40.5.84\...) es alcanzable
     * antes de llamar is_file(), evitando que Windows congele PHP 21 segundos cuando la VPN no está activa.
     */
    private function rutaUncAccesibleRapida(string $ruta): bool
    {
        if (!preg_match('/^\\\\\\\\([^\\\\]+)\\\\/', $ruta, $m)) {
            return true;
        }
        $host = $m[1];
        return (bool) \Illuminate\Support\Facades\Cache::remember('smb_reachable_' . md5($host), 60, function () use ($host) {
            $fp = @fsockopen($host, 445, $errno, $errstr, 0.15);
            if ($fp) {
                fclose($fp);
                return true;
            }
            return false;
        });
    }

    private function esDispositivoMovil(Request $request): bool
    {
        $ua = (string) $request->userAgent();
        return (bool) preg_match('/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini|Mobile/i', $ua);
    }

    private function obtenerPcActual(Request $request, ?User $usuario = null): string
    {
        $pcSesion = trim((string) $request->session()->get('pc_seleccionada', ''));
        if ($pcSesion !== '') {
            return $pcSesion;
        }
        if ($usuario) {
            if (\Illuminate\Support\Facades\Schema::hasTable('usuario_equipos')) {
                $asignados = \App\Models\UsuarioEquipo::where('user_id', $usuario->id)
                    ->orderByDesc('updated_at')
                    ->get();
                if ($asignados->isNotEmpty()) {
                    $nums = $asignados->map(fn ($e) => $e->numero_pc ?: $e->no_serie)->filter()->unique()->values()->all();
                    if (!empty($nums)) {
                        return implode(', ', $nums);
                    }
                }
            }
            if (!empty($usuario->equipo_no_serie)) {
                $pcLocal = \App\Models\PcCaptura::where('no_serie', $usuario->equipo_no_serie)->value('numero_pc');
                return $pcLocal ?: (string) $usuario->equipo_no_serie;
            }
        }
        return (string) $request->ip();
    }

    /**
     * Evalúa si el usuario está dentro de su horario laboral (turno asignado).
     * Los superadmin/administrador no son bloqueados.
     * Si el turno ya terminó pero el capturista tiene un archivo `en_captura`,
     * se le permite guardar ese último registro y luego se bloquea la estación.
     */
    private function evaluarHorarioUsuario(?User $usuario, bool $permitirUltimoConSesion = false, ?ArchivoSesion $sesionActiva = null): array
    {
        if (!$usuario || $usuario->hasAnyRole(['superadmin', 'administrador'])) {
            return ['permitido' => true, 'en_horario' => true, 'ultimo_registro_gracia' => false, 'mensaje' => null, 'turno_texto' => null];
        }

        $turno = $usuario->turnoRelacion;
        if (!$turno || !$turno->estatus) {
            return ['permitido' => true, 'en_horario' => true, 'ultimo_registro_gracia' => false, 'mensaje' => null, 'turno_texto' => null];
        }

        $ahora = now();
        $enHorario = $turno->estaEnHorario($ahora);
        $rango = $turno->rangoTexto();

        if ($enHorario) {
            return [
                'permitido'              => true,
                'en_horario'             => true,
                'ultimo_registro_gracia' => false,
                'mensaje'                => null,
                'turno_texto'            => $rango,
                'turno_nombre'           => $turno->nombre,
                'hora_entrada'           => substr((string) $turno->hora_entrada, 0, 5),
                'hora_salida'            => substr((string) $turno->hora_salida, 0, 5),
                'cruza_medianoche'       => (bool) $turno->cruza_medianoche,
            ];
        }

        // Fuera de horario: si ya tenía un archivo abierto en_captura y está guardándolo, permitir guardar este último registro
        if ($permitirUltimoConSesion && $sesionActiva && $sesionActiva->estado === 'en_captura') {
            return [
                'permitido'              => true,
                'en_horario'             => false,
                'ultimo_registro_gracia' => true,
                'mensaje'                => "Tu horario laboral ({$rango}) ya finalizó. Este último registro se guardó correctamente, pero ya no podrás capturar más hasta tu próximo turno.",
                'turno_texto'            => $rango,
                'turno_nombre'           => $turno->nombre,
                'hora_entrada'           => substr((string) $turno->hora_entrada, 0, 5),
                'hora_salida'            => substr((string) $turno->hora_salida, 0, 5),
                'cruza_medianoche'       => (bool) $turno->cruza_medianoche,
            ];
        }

        return [
            'permitido'              => false,
            'en_horario'             => false,
            'ultimo_registro_gracia' => false,
            'mensaje'                => "Fuera de horario laboral. Tu turno asignado es {$rango} y la hora actual del servidor es " . $ahora->format('H:i:s') . '.',
            'turno_texto'            => $rango,
            'turno_nombre'           => $turno->nombre,
            'hora_entrada'           => substr((string) $turno->hora_entrada, 0, 5),
            'hora_salida'            => substr((string) $turno->hora_salida, 0, 5),
            'cruza_medianoche'       => (bool) $turno->cruza_medianoche,
        ];
    }

    /**
     * Muestra la vista de captura con los catálogos y rutas configuradas inyectados.
     */
    public function index(Request $request)
    {
        // Bloquear acceso desde celulares / dispositivos móviles
        if ($this->esDispositivoMovil($request)) {
            return response()->view('operacion.bloqueo_movil', [], 200);
        }

        $usuario = Auth::user();
        $sesionActivaUsuario = $usuario
            ? ArchivoSesion::where('user_id', $usuario->id)->where('estado', 'en_captura')->first()
            : null;
        $estadoHorario = $this->evaluarHorarioUsuario($usuario, true, $sesionActivaUsuario);

        // Al entrar o recargar la vista de captura, liberar cualquier PDF previo en_captura del usuario
        // (tanto en archivos_sesiones como en indice_archivos_pdfs) para que nunca queden colgados al recargar.
        if ($usuario) {
            $idsLiberar = ArchivoSesion::where('user_id', $usuario->id)
                ->where('estado', 'en_captura')
                ->pluck('indice_pdf_id')
                ->filter()
                ->map(fn ($v) => (int) $v)
                ->all();
            ArchivoSesion::where('user_id', $usuario->id)
                ->where('estado', 'en_captura')
                ->delete();
            $indiceLocalIdx = app(IndicePdfLocalService::class);
            if ($indiceLocalIdx->estaActivo()) {
                $indiceLocalIdx->liberarUsuario((int) $usuario->id);
                if (!empty($idsLiberar)) {
                    $indiceLocalIdx->liberar($idsLiberar);
                }
            }
        }
        $pcSeleccionada = $this->obtenerPcActual($request, $usuario);
        $servidorTimestampMs = now()->timestamp * 1000;
        $servidorZonaHoraria = config('app.timezone', 'America/Mexico_City');
        $anios = Anio::where('estatus', 1)->pluck('nombre')->toArray();
        if (empty($anios)) {
            $anios = ['2018', '2019', '2020', '2021', '2022', '2023', '2024', '2025', '2026'];
        }

        $delegaciones = Delegaciones::where('estatus', 1)->get()->map(function ($del) {
            $clave = str_pad($del->clave ?? $del->id, 2, '0', STR_PAD_LEFT);
            return [
                'id' => $del->id,
                'clave' => $clave,
                'nombre' => $del->nombre,
            ];
        })->toArray();

        $municipios = Municipios::orderBy('clave')->get(['id', 'nombre', 'clave'])->toArray();

        $rutasPorTipo = config('captura_pdf.rutas_por_tipo', []);
        // Temporalmente solo trabajamos con Sellos (registros, catastro y notarias comentados)
        $tiposActivos = ['sellos']; // ['registros', 'sellos', 'catastro', 'notarias']
        $directoriosPorDefecto = [];
        foreach ($rutasPorTipo as $tipo => $listaRutas) {
            if (!in_array($tipo, $tiposActivos, true)) {
                continue;
            }
            $reglas = match ($tipo) {
                'registros' => ['Regla1'],
                'sellos'    => ['Regla2'],
                default     => ['Regla2'],
            };
            foreach ($listaRutas as $r) {
                $directoriosPorDefecto[] = [
                    'id'      => $r['id'],
                    'tipo'    => strtoupper($tipo),
                    'entrega' => $r['entrega'] ?? '',
                    'nombre'  => '[' . strtoupper($tipo) . '] ' . $r['nombre'],
                    'reglas'  => $reglas,
                ];
            }
        }

        $asignacionUsuario = AsignacionCapturaUsuario::with('delegacion')
            ->where('user_id', Auth::id())
            ->where('activo', true)
            ->first();

        $catalogoInconsistencias = $this->obtenerCatalogoInconsistenciasOrdenado();

        // Si en algún servidor aún no se ha ejecutado el seeder, sembrar el catálogo base automáticamente
        if ($catalogoInconsistencias->isEmpty()) {
            $baseInc = [
                ['codigo' => 'P',  'motivo_rechazo' => 'POST-IT',                                               'accion_correctiva' => 'Retirar post-it y reescanear'],
                ['codigo' => 'HE', 'motivo_rechazo' => 'HOJA ENCIMADA',                                         'accion_correctiva' => 'Separar hojas y reescanear'],
                ['codigo' => 'SC', 'motivo_rechazo' => 'SIN CARÁTULAS',                                         'accion_correctiva' => 'Localizar carátulas y completar escaneo'],
                ['codigo' => 'SA', 'motivo_rechazo' => 'SIN ANEXOS',                                            'accion_correctiva' => 'Localizar anexos faltantes y completar'],
                ['codigo' => 'NL', 'motivo_rechazo' => 'NO LEGIBLES',                                           'accion_correctiva' => 'Solicitar reescaneo legible'],
                ['codigo' => 'HD', 'motivo_rechazo' => 'HOJAS DOBLADAS',                                        'accion_correctiva' => 'Desdoblar hojas y reescanear'],
                ['codigo' => 'AD', 'motivo_rechazo' => 'ARCHIVO DAÑADO',                                        'accion_correctiva' => 'Regenerar archivo PDF'],
                ['codigo' => 'SD', 'motivo_rechazo' => 'SIN DÚPLEX',                                            'accion_correctiva' => 'Reescanear en modo dúplex'],
                ['codigo' => 'SF', 'motivo_rechazo' => 'SIN FIRMA',                                             'accion_correctiva' => 'Verificar firma en libro físico'],
                ['codigo' => 'AC', 'motivo_rechazo' => 'ANEXO NO COINCIDE',                                     'accion_correctiva' => 'Verificar y corregir anexo correspondiente'],
                ['codigo' => 'EE', 'motivo_rechazo' => 'ERROR DE ESCANEO (IMÁGENES DE LADO CON BORDES NEGROS)', 'accion_correctiva' => 'Reescanear y recortar bordes correctamente'],
                ['codigo' => 'NC', 'motivo_rechazo' => 'NO COINCIDEN ANEXO CON REGISTRO',                       'accion_correctiva' => 'Cotejar anexo contra registro original'],
                ['codigo' => 'RI', 'motivo_rechazo' => 'REGISTRO INCOMPLETO',                                   'accion_correctiva' => 'Completar escaneo del registro'],
                ['codigo' => 'II', 'motivo_rechazo' => 'IMPOSIBLE INDEXAR',                                     'accion_correctiva' => 'Revisar con supervisor para indexación'],
                ['codigo' => 'RS', 'motivo_rechazo' => 'REQUIERE SEPARADO',                                     'accion_correctiva' => 'Separar documentos en archivos individuales'],
                ['codigo' => 'SS', 'motivo_rechazo' => 'SIN SELLO',                                             'accion_correctiva' => 'Verificar sello en libro físico'],
                ['codigo' => 'EI', 'motivo_rechazo' => 'ERROR DE INDEXACIÓN',                                   'accion_correctiva' => 'Corregir captura / reindexar documento'],
            ];
            foreach ($baseInc as $rowInc) {
                CatalogoInconsistencia::firstOrCreate(
                    ['codigo' => $rowInc['codigo']],
                    array_merge($rowInc, ['activo' => true])
                );
            }
            $catalogoInconsistencias = $this->obtenerCatalogoInconsistenciasOrdenado();
        }

        // Determinar modo de operación según el rol del usuario:
        // - Captura -> siempre 'captura'
        // - Calidad -> siempre 'muestreo'
        // - Admin / Superadmin -> 'muestreo' si viene ?modo=muestreo, si no 'captura'
        $esRolCalidad = $usuario && $usuario->hasRole('Calidad') && !$usuario->hasRole('Captura');
        $esAdmin = $usuario && $usuario->hasAnyRole(['superadmin', 'administrador']);
        $modoOperacion = ($esRolCalidad || ($esAdmin && $request->query('modo') === 'muestreo'))
            ? 'muestreo'
            : 'captura';

        $reglasDigitosSellos = config('reglas_digitos_sellos', []);

        $catalogoFraccionamientosPorId = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('fraccionamientos_y_colonias')) {
            $rowsFracc = FraccionamientoColonia::orderBy('id')->get(['id', 'nombre']);
            foreach ($rowsFracc as $rf) {
                $norm = $this->normalizarNombreFraccionamiento((string) $rf->nombre);
                if ($norm !== '') {
                    $catalogoFraccionamientosPorId[(int) $rf->id] = $norm;
                }
            }
        }

        $documentoReglasPendiente = null;
        if ($usuario && \Illuminate\Support\Facades\Schema::hasTable('documento_reglas')) {
            $docVigente = \App\Models\DocumentoReglas::vigente();
            if ($docVigente) {
                $yaAcepto = \App\Models\DocumentoReglaAceptacion::where('documento_regla_id', $docVigente->id)
                    ->where('user_id', $usuario->id)
                    ->exists();
                if (!$yaAcepto) {
                    $documentoReglasPendiente = $docVigente;
                }
            }
        }

        return view('operacion.estacion_captura', compact(
            'anios',
            'delegaciones',
            'municipios',
            'directoriosPorDefecto',
            'asignacionUsuario',
            'catalogoInconsistencias',
            'estadoHorario',
            'pcSeleccionada',
            'servidorTimestampMs',
            'servidorZonaHoraria',
            'modoOperacion',
            'reglasDigitosSellos',
            'catalogoFraccionamientosPorId',
            'documentoReglasPendiente'
        ));
    }

    /**
     * Filtra el catálogo de localidades por municipio (alimentado por LocalidadesSeeder).
     */
    public function obtenerLocalidades(Request $request)
    {
        $municipioId = $request->query('municipio_id');
        $busqueda = trim((string) $request->query('q', ''));

        $query = Localidades::query();
        if ($municipioId) {
            $query->where('municipio', $municipioId);
        }
        if ($busqueda !== '') {
            $query->where(function ($q) use ($busqueda) {
                $q->where('nombre', 'like', "%{$busqueda}%")
                  ->orWhere('clave', 'like', "%{$busqueda}%");
            });
        }

        return response()->json([
            'ok' => true,
            'localidades' => $query->orderBy('clave')->limit(300)->get(['id', 'municipio', 'nombre', 'clave']),
        ]);
    }

    // =========================================================
    // BÚSQUEDA AUTOMÁTICA DE LOTE
    // =========================================================

    /**
     * Resuelve la ruta física raíz tanto para los discos clásicos como para las
     * entregas configuradas en config/captura_pdf.php.
     */
    private function obtenerRutaRaizConfigurada(string $identificador): ?string
    {
        $rutasPorTipo = config('captura_pdf.rutas_por_tipo', []);
        foreach ($rutasPorTipo as $lista) {
            foreach ($lista as $item) {
                if (($item['id'] ?? '') === $identificador) {
                    return $item['ruta'];
                }
            }
        }
        $discos = config('captura_pdf.discos_stellum', []);
        if (isset($discos[$identificador])) {
            return $discos[$identificador];
        }
        return null;
    }

    /**
     * Busca el primer lote libre en el disco/entrega y delegación indicados.
     * Registra el lote como 'en_proceso' en la BD para bloquearlo.
     */
    /**
     * Asigna un único archivo PDF libre al capturista (bloqueo por archivo individual en archivos_sesiones).
     * Reanuda automáticamente si el usuario ya tiene un archivo en_captura no expirado.
     */
    public function buscarPdf(Request $request)
    {
        $disco = $request->query('disco') ?: 'entrega_1_sellos';
        $delegacionId = $request->query('delegacion_id');
        $usuario = Auth::user();
        $userId = $usuario?->id;
        $tipoDoc = 'sellos';

        $esRolCalidad = $usuario && $usuario->hasRole('Calidad') && !$usuario->hasRole('Captura');
        $esAdmin = $usuario && $usuario->hasAnyRole(['superadmin', 'administrador']);
        $esModoMuestreo = $esRolCalidad || ($esAdmin && $request->query('modo') === 'muestreo');

        // Helper para extraer etiqueta corta de botón (ej. número de registro/inscripción "0063" o "0001")
        $extraerEtiqueta = function (string $nombreSinExt, int $orden): string {
            if (preg_match('/_(?:18|19|20)\d{2}_([A-Z0-9]{1,8})(?:_|$)/i', $nombreSinExt, $m)) {
                return strtoupper($m[1]);
            }
            return str_pad((string) $orden, 4, '0', STR_PAD_LEFT);
        };

        // =========================================================================
        // FLUJO EN MODO MUESTREO (ROL CALIDAD)
        // Solo entrega archivos de muestreos previamente generados (control_muestreos.estado = 'en_proceso')
        // =========================================================================
        if ($esModoMuestreo) {
            $evalHorarioMuestreo = $this->evaluarHorarioUsuario($usuario, false, null);
            if (!$evalHorarioMuestreo['permitido']) {
                return response()->json([
                    'ok'            => false,
                    'fuera_horario' => true,
                    'mensaje'       => $evalHorarioMuestreo['mensaje'],
                ], 403);
            }

            // Reanudar archivo de muestreo que este usuario ya tenga en_captura, o tomar el siguiente pendiente
            $itemMuestreo = ArchivoMuestreo::with('controlMuestreo')
                ->whereHas('controlMuestreo', fn ($q) => $q->where('estado', 'en_proceso'))
                ->where('calidad_user_id', $userId)
                ->where('estado', 'en_captura')
                ->orderBy('id')
                ->first();

            if (!$itemMuestreo) {
                $itemMuestreo = ArchivoMuestreo::with('controlMuestreo')
                    ->whereHas('controlMuestreo', fn ($q) => $q->where('estado', 'en_proceso'))
                    ->where('estado', 'pendiente')
                    ->where(function ($q) use ($userId) {
                        $q->where('calidad_user_id', $userId)
                          ->orWhereNull('calidad_user_id');
                    })
                    ->orderByRaw('CASE WHEN calidad_user_id = ? THEN 0 ELSE 1 END', [$userId ?? 0])
                    ->orderBy('id')
                    ->first();

                if ($itemMuestreo) {
                    $itemMuestreo->update([
                        'estado'          => 'en_captura',
                        'calidad_user_id' => $userId,
                        'tomado_en'       => now(),
                    ]);
                }
            }

            if (!$itemMuestreo) {
                return response()->json([
                    'ok'      => false,
                    'modo'    => 'muestreo',
                    'mensaje' => 'No hay muestreos generados pendientes por trabajar. Primero debe generarse el muestreo con el botón "Generar Muestreo".',
                ]);
            }

            $delMuestreo = $itemMuestreo->delegacion_id ? Delegaciones::find($itemMuestreo->delegacion_id) : null;
            if (!$delMuestreo && preg_match('/^(\d{2})[_-]/', (string) $itemMuestreo->archivo_capturado, $mDel)) {
                $delMuestreo = Delegaciones::where('clave', $mDel[1])->first();
            }

            $ctrl = $itemMuestreo->controlMuestreo;
            return response()->json([
                'ok'         => true,
                'modo'       => 'muestreo',
                'fuente'     => $itemMuestreo->indice_pdf_id ? 'stellum' : 'directorio_directo',
                'lote_id'    => $itemMuestreo->id,
                'lote'       => "Muestreo #{$ctrl->id} ({$ctrl->fecha_laboral} · {$ctrl->turno})",
                'delegacion' => $delMuestreo ? [
                    'id'     => $delMuestreo->id,
                    'clave'  => str_pad($delMuestreo->clave ?? $delMuestreo->id, 2, '0', STR_PAD_LEFT),
                    'nombre' => $delMuestreo->nombre,
                ] : null,
                'muestreo_info' => [
                    'control_id'         => $ctrl->id,
                    'fecha_laboral'      => $ctrl->fecha_laboral,
                    'turno'              => $ctrl->turno,
                    'regla'              => $ctrl->regla,
                    'revisados'          => $ctrl->revisados,
                    'muestra'            => $ctrl->muestra,
                    'errores_detectados' => $ctrl->errores_detectados,
                    'errores_permitidos' => $ctrl->errores_permitidos,
                ],
                'archivos' => [[
                    'sesion_id'        => $itemMuestreo->id,
                    'muestreo_item_id' => $itemMuestreo->id,
                    'indice_pdf_id'    => $itemMuestreo->indice_pdf_id,
                    'ruta'             => $itemMuestreo->indice_pdf_id ? ('stellum:' . $itemMuestreo->indice_pdf_id) : $itemMuestreo->ruta_origen,
                    'ruta_origen'      => $itemMuestreo->ruta_origen,
                    'nombre'           => $itemMuestreo->archivo_capturado,
                    'etiqueta_boton'   => $extraerEtiqueta((string) $itemMuestreo->archivo_capturado, 1),
                    'paginas'          => (int) ($itemMuestreo->paginas ?: 1),
                    'hash'             => $itemMuestreo->hash,
                    'tipo'             => 'sellos',
                ]],
                'mismo_hash' => false,
                'total'      => 1,
            ]);
        }

        // 0. Liberar sesiones expiradas (> 45 min inactivas)
        $idsExpirados = ArchivoSesion::where('estado', 'en_captura')
            ->whereNotNull('expira_en')
            ->where('expira_en', '<', now())
            ->pluck('indice_pdf_id')
            ->filter()
            ->values()
            ->all();

        ArchivoSesion::where('estado', 'en_captura')
            ->whereNotNull('expira_en')
            ->where('expira_en', '<', now())
            ->delete();

        if (!empty($idsExpirados)) {
            app(IndicePdfLocalService::class)->liberar($idsExpirados);
        }

        // 0.2. Garantizar que ningún PDF o hash esté asignado a dos capturistas al mismo tiempo
        // y enviar automáticamente a inconsistencias cualquier archivo mal nombrado con "N-" (posible boleta de inscripción).
        $autoInconsistenciasCount = 0;
        $esPosibleBoletaN = static function (string $nombre): bool {
            return (bool) preg_match('/(?:^|_)N-/i', $nombre);
        };
        $enviarAutoInconsistenciaBoleta = function (array $datosPdf, ?Delegaciones $delObj) use ($usuario, $request, $tipoDoc): bool {
            $indiceId = !empty($datosPdf['id']) ? (int) $datosPdf['id'] : null;
            $nombreLimpio = preg_replace('/\.pdf$/i', '', trim((string) ($datosPdf['nombre'] ?? 'archivo')));
            $rutaOrig = (string) ($datosPdf['ruta'] ?? ($indiceId ? ('stellum:' . $indiceId) : ''));
            $rutaHash = hash('sha256', $rutaOrig);
            $hashPdf = trim((string) ($datosPdf['hash'] ?? '')) ?: null;
            $paginas = max(1, (int) ($datosPdf['paginas'] ?? 1));

            $tablaAud = match ($tipoDoc) {
                'sellos'   => 'auditoria_sellos',
                'notarias' => 'auditoria_notarias',
                'catastro' => 'auditoria_catastro',
                default    => 'auditoria_registros',
            };

            $yaRegistrado = DB::table($tablaAud)
                ->where(function ($q) use ($indiceId, $nombreLimpio) {
                    if ($indiceId) {
                        $q->where('indice_pdf_id', $indiceId);
                    } else {
                        $q->where('archivo_original', $nombreLimpio);
                    }
                })
                ->where('accion', '!=', 'rotar_pagina')
                ->exists();

            if (!$yaRegistrado) {
                $carpetaPadre = $rutaOrig !== '' ? basename(dirname(str_replace('\\', '/', $rutaOrig))) : '';
                $lote = ($carpetaPadre !== '' && $carpetaPadre !== '.' && $carpetaPadre !== '/') ? $carpetaPadre : 'LOTE_GENERAL';
                $registro = [
                    'fecha_hora'                => now()->format('Y-m-d H:i:s'),
                    'turno'                     => $usuario?->turnoRelacion?->nombre ?? $usuario?->turno ?? 'Matutino',
                    'user_id'                   => $usuario?->id,
                    'categoria'                 => 'Captura',
                    'pc'                        => $this->obtenerPcActual($request, $usuario),
                    'directorio'                => $delObj?->nombre ?? 'GENERAL',
                    'lote'                      => $lote,
                    'accion'                    => 'inconsistencia',
                    'archivo_original'          => $nombreLimpio,
                    'archivo_nuevo'             => $nombreLimpio,
                    'ruta'                      => $rutaOrig,
                    'ruta_origen'               => $rutaOrig,
                    'ruta_propuesta'            => null,
                    'ruta_destino'              => null,
                    'hash'                      => $hashPdf,
                    'archivo_danado'            => false,
                    'indice_pdf_id'             => $indiceId,
                    'revisar'                   => false,
                    'inconsistencia_codigo'     => 'II',
                    'inconsistencia_estado'     => 'pendiente',
                    'inconsistencia_comentario' => 'Posible archivo boleta de inscripción',
                    'estado_aplicacion'         => 'pendiente',
                    'detalles'                  => 'Posible archivo boleta de inscripción (enviado automáticamente a inconsistencias por contener N-).',
                    'paginas'                   => $paginas,
                    'tiempo_captura'            => 0,
                    'created_at'                => now(),
                    'updated_at'                => now(),
                ];
                if (in_array($tipoDoc, ['registros', 'sellos'], true)) {
                    $registro['delegacion_id'] = $delObj?->id;
                }
                if ($tipoDoc === 'sellos') {
                    $registro['hash_anterior'] = $hashPdf;
                    $registro['hash_nuevo']    = $hashPdf;
                }
                DB::table($tablaAud)->insert($registro);
            }

            if ($indiceId) {
                $sesExistente = ArchivoSesion::where('indice_pdf_id', $indiceId)->first();
                if ($sesExistente) {
                    $sesExistente->update([
                        'estado'        => 'completado',
                        'completado_en' => now(),
                    ]);
                } else {
                    try {
                        ArchivoSesion::create([
                            'user_id'        => $usuario?->id,
                            'indice_pdf_id'  => $indiceId,
                            'disco'          => 'indice_archivos_pdfs',
                            'tipo_archivo'   => $tipoDoc,
                            'delegacion_id'  => $delObj?->id,
                            'pc'             => $this->obtenerPcActual($request, $usuario),
                            'archivo_nombre' => $nombreLimpio,
                            'ruta_origen'    => $rutaOrig,
                            'ruta_hash'      => $rutaHash,
                            'paginas'        => $paginas,
                            'hash_pdf'       => $hashPdf,
                            'estado'         => 'completado',
                            'tomado_en'      => now(),
                            'completado_en'  => now(),
                            'expira_en'      => now()->addMinutes(15),
                        ]);
                    } catch (\Throwable $e) {
                        // Si ya existía por concurrencia, continuar
                    }
                }
            }
            return true;
        };

        if ($userId) {
            $misActivas = ArchivoSesion::where('user_id', $userId)->where('estado', 'en_captura')->get();
            foreach ($misActivas as $miSes) {
                if ($esPosibleBoletaN((string) $miSes->archivo_nombre)) {
                    $delMi = $miSes->delegacion_id ? Delegaciones::find($miSes->delegacion_id) : null;
                    $enviarAutoInconsistenciaBoleta([
                        'id'      => $miSes->indice_pdf_id,
                        'nombre'  => $miSes->archivo_nombre,
                        'ruta'    => $miSes->ruta_origen,
                        'hash'    => $miSes->hash_pdf,
                        'paginas' => $miSes->paginas,
                    ], $delMi);
                    $autoInconsistenciasCount++;
                    continue;
                }
                $hMi = trim((string) $miSes->hash_pdf);
                $idMi = $miSes->indice_pdf_id ? (int) $miSes->indice_pdf_id : null;
                $colisionOtro = ArchivoSesion::where('user_id', '!=', $userId)
                    ->where(function ($q) use ($miSes, $idMi, $hMi) {
                        // Si otro usuario ya completó este EXACTO archivo (mismo ruta_hash o indice_pdf_id)
                        $q->where(function ($qComp) use ($miSes, $idMi) {
                            $qComp->where('estado', 'completado')
                                ->where(function ($qId) use ($miSes, $idMi) {
                                    $qId->where('ruta_hash', $miSes->ruta_hash);
                                    if ($idMi) {
                                        $qId->orWhere('indice_pdf_id', $idMi);
                                    }
                                });
                        })
                        // O si otro usuario tiene actualmente en_captura o pospuesto este archivo o su mismo hash (con sesión anterior)
                        ->orWhere(function ($qAct) use ($miSes, $idMi, $hMi) {
                            $qAct->whereIn('estado', ['en_captura', 'pospuesto'])
                                ->where('id', '<', $miSes->id)
                                ->where(function ($qId) use ($miSes, $idMi, $hMi) {
                                    $qId->where('ruta_hash', $miSes->ruta_hash);
                                    if ($idMi) {
                                        $qId->orWhere('indice_pdf_id', $idMi);
                                    }
                                    if ($hMi !== '') {
                                        $qId->orWhere('hash_pdf', $hMi)
                                            ->orWhere('hash_anterior', $hMi)
                                            ->orWhere('hash_nuevo', $hMi);
                                    }
                                });
                        });
                    })
                    ->exists();
                if ($colisionOtro) {
                    $miSes->delete();
                }
            }
        }

        // 0.5. Si el usuario tiene PDFs pospuestos ("skipeados") cuyo horario de liberación (siguiente turno) ya llegó,
        // reactivarlos exclusivamente para este mismo usuario
        if ($userId) {
            $pospuestoListo = ArchivoSesion::where('user_id', $userId)
                ->where('estado', 'pospuesto')
                ->whereNotNull('liberado_a_partir_de')
                ->where('liberado_a_partir_de', '<=', now())
                ->orderBy('liberado_a_partir_de')
                ->first();

            if ($pospuestoListo) {
                $hashPospuesto = trim((string) $pospuestoListo->hash_pdf);
                $queryReactivar = ArchivoSesion::where('user_id', $userId)
                    ->where('estado', 'pospuesto');
                if ($hashPospuesto !== '') {
                    $queryReactivar->where('hash_pdf', $hashPospuesto);
                } else {
                    $queryReactivar->where('id', $pospuestoListo->id);
                }
                $queryReactivar->update([
                    'estado'               => 'en_captura',
                    'tomado_en'            => now(),
                    'expira_en'            => now()->addMinutes(15),
                    'liberado_a_partir_de' => null,
                ]);
            }
        }

        // 1. Reanudar o gestionar las 2 sesiones activas por usuario (1 PDF en trabajo + 1 PDF precargado en segundo plano)
        $esPrefetch = $request->boolean('prefetch');
        $sesionesActivas = ArchivoSesion::where('user_id', $userId)
            ->where('estado', 'en_captura')
            ->orderBy('id')
            ->get();
        $sesionActiva = $sesionesActivas->first();

        // Verificar bloqueo por horario laboral en backend
        $evalHorario = $this->evaluarHorarioUsuario($usuario, true, $sesionActiva);
        if (!$evalHorario['permitido']) {
            return response()->json([
                'ok'            => false,
                'fuera_horario' => true,
                'mensaje'       => $evalHorario['mensaje'],
            ], 403);
        }

        // Agrupar sesiones activas por documento/hash para distinguir el PDF #1 (actual) del PDF #2 (precargado en sesión)
        $gruposActivos = [];
        foreach ($sesionesActivas as $ses) {
            $keyGrupo = trim((string) $ses->hash_pdf) !== ''
                ? ('hash_' . strtolower(trim((string) $ses->hash_pdf)))
                : ('sesion_' . $ses->id);
            $gruposActivos[$keyGrupo][] = $ses;
        }
        $listaGruposActivos = array_values($gruposActivos);

        $formatearGrupoSesion = function (array $grupoSesiones) use ($extraerEtiqueta, $userId): array {
            $primera = $grupoSesiones[0];
            $hashGrupo = trim((string) ($primera->hash_pdf ?? ''));

            // Si el PDF pertenece a un grupo con el mismo hash y el usuario ya capturó algunos sellos pero aún le faltan otros
            // (por ejemplo tras recargar la página), incluir los hermanos del mismo lote marcando capturado=true en los ya completados
            // (excluyendo los que fueron marcados como eliminar/mover_libros/inconsistencia).
            if ($hashGrupo !== '' && $userId) {
                $ventanaInicio = $primera->tomado_en ? $primera->tomado_en->copy()->subMinutes(5) : now()->subMinutes(5);
                $todasDelGrupo = ArchivoSesion::where('user_id', $userId)
                    ->where(function ($q) use ($hashGrupo) {
                        $q->where('hash_pdf', $hashGrupo)
                          ->orWhere('hash_anterior', $hashGrupo)
                          ->orWhere('hash_nuevo', $hashGrupo);
                    })
                    ->where(function ($q) use ($ventanaInicio) {
                        $q->where('estado', 'en_captura')
                          ->orWhere(function ($q2) use ($ventanaInicio) {
                              $q2->where('estado', 'completado')
                                 ->where('tomado_en', '>=', $ventanaInicio);
                          });
                    })
                    ->orderBy('id')
                    ->get();

                if ($todasDelGrupo->count() > count($grupoSesiones)) {
                    $grupoSesiones = $todasDelGrupo->all();
                    $primera = $grupoSesiones[0];
                }
            }

            $delGrupo = $primera->delegacion_id ? Delegaciones::find($primera->delegacion_id) : null;
            if (!$delGrupo && preg_match('/^(\d{2})[_-]/', (string) $primera->archivo_nombre, $mDel)) {
                $delGrupo = Delegaciones::where('clave', $mDel[1])->first();
            }
            $archivosGrupo = [];
            $primeraPendiente = null;
            foreach (array_values($grupoSesiones) as $idx => $ses) {
                $yaCapturado = ($ses->estado === 'completado');
                $nombreCapturado = null;
                $auditoriaIdSes = null;
                if ($yaCapturado) {
                    $audPrev = DB::table('auditoria_sellos')
                        ->when($userId, fn ($q) => $q->where('user_id', $userId))
                        ->where(function ($q) use ($ses) {
                            if ($ses->indice_pdf_id) {
                                $q->where('indice_pdf_id', $ses->indice_pdf_id);
                            } else {
                                $q->where('archivo_original', preg_replace('/\.pdf$/i', '', (string) $ses->archivo_nombre));
                            }
                        })
                        ->where('accion', '!=', 'rotar_pagina')
                        ->orderByDesc('id')
                        ->first(['id', 'archivo_nuevo', 'accion']);
                    // Si el hermano fue eliminado explícitamente (×), movido a libros o marcado como inconsistencia,
                    // NO volver a mostrarlo en la barra como "ya capturado".
                    if ($audPrev && in_array($audPrev->accion, ['eliminar', 'no_considerado', 'mover_libros', 'inconsistencia'], true)) {
                        continue;
                    }
                    if ($audPrev) {
                        $auditoriaIdSes = (int) $audPrev->id;
                        $nombreCapturado = $audPrev->archivo_nuevo ?: null;
                    }
                }
                if (!$yaCapturado && !$primeraPendiente) {
                    $primeraPendiente = $ses;
                }
                $archivosGrupo[] = [
                    'sesion_id'        => $ses->id,
                    'auditoria_id'     => $auditoriaIdSes,
                    'indice_pdf_id'    => $ses->indice_pdf_id,
                    'ruta'             => $ses->indice_pdf_id ? ('stellum:' . $ses->indice_pdf_id) : $ses->ruta_origen,
                    'ruta_origen'      => $ses->ruta_origen,
                    'nombre'           => $ses->archivo_nombre,
                    'nombre_capturado' => $nombreCapturado,
                    'etiqueta_boton'   => $extraerEtiqueta((string) $ses->archivo_nombre, count($archivosGrupo) + 1),
                    'paginas'          => (int) $ses->paginas,
                    'hash'             => $ses->hash_pdf,
                    'hash_anterior'    => $ses->hash_anterior ?: $ses->hash_pdf,
                    'hash_nuevo'       => $ses->hash_nuevo,
                    'tipo'             => $ses->tipo_archivo,
                    'capturado'        => $yaCapturado,
                ];
            }
            $activaRef = $primeraPendiente ?: $primera;
            return [
                'ok'         => true,
                'fuente'     => $activaRef->indice_pdf_id ? 'stellum' : 'directorio_directo',
                'lote_id'    => $activaRef->id,
                'lote'       => $activaRef->archivo_nombre,
                'delegacion' => $delGrupo ? [
                    'id'     => $delGrupo->id,
                    'clave'  => str_pad($delGrupo->clave ?? $delGrupo->id, 2, '0', STR_PAD_LEFT),
                    'nombre' => $delGrupo->nombre,
                ] : null,
                'archivos'   => $archivosGrupo,
                'mismo_hash' => count($archivosGrupo) > 1,
                'total'      => count($archivosGrupo),
            ];
        };

        if ($sesionesActivas->isNotEmpty()) {
            ArchivoSesion::whereIn('id', $sesionesActivas->pluck('id'))
                ->update(['expira_en' => now()->addMinutes(15)]);

            // Si es petición de precarga en segundo plano (prefetch=1):
            // - Nunca devolver el mismo grupo/hash que el usuario ya tiene activo en pantalla.
            // - Si ya existe otro grupo activo en sesión distinto al actual, devolver ese sin abrir un 3.º.
            // - Si solo tiene 1 PDF en sesión (el actual), continuar abajo para asignarle el 2.º PDF en archivos_sesiones.
            if ($esPrefetch) {
                $excluirHash = strtolower(trim((string) $request->query('excluir_hash', '')));
                $excluirSesIds = array_values(array_filter(array_map(
                    'intval',
                    explode(',', (string) $request->query('excluir_sesion_ids', ''))
                )));

                $grupoPrefetch = null;
                foreach ($listaGruposActivos as $idxG => $gSes) {
                    $hG = strtolower(trim((string) ($gSes[0]->hash_pdf ?? '')));
                    $idsG = array_map(fn ($s) => (int) $s->id, $gSes);
                    $esMismoQueActual = ($excluirHash !== '' && $hG !== '' && $hG === $excluirHash)
                        || (!empty($excluirSesIds) && count(array_intersect($idsG, $excluirSesIds)) > 0);
                    if ($esMismoQueActual) {
                        continue;
                    }
                    // Compatibilidad si un cliente viejo no envía exclusión: omitir el 1.er grupo activo
                    if ($excluirHash === '' && empty($excluirSesIds) && $idxG === 0) {
                        continue;
                    }
                    $grupoPrefetch = $gSes;
                    break;
                }

                if ($grupoPrefetch !== null) {
                    $payloadPrefetch = $formatearGrupoSesion($grupoPrefetch);
                    $payloadPrefetch['prefetch'] = true;
                    return response()->json($payloadPrefetch);
                }

                if (count($listaGruposActivos) >= 2) {
                    return response()->json([
                        'ok'       => false,
                        'prefetch' => true,
                        'mensaje'  => 'Ya existen grupos activos en sesión.',
                    ]);
                }
            } else {
                // Petición principal: devolver el PDF #1 como activo y, si ya existe el PDF #2 en sesión, adjuntarlo en prefetch_data
                $payloadPrincipal = $formatearGrupoSesion($listaGruposActivos[0]);
                if (count($listaGruposActivos) >= 2) {
                    $payloadPrincipal['prefetch_data'] = $formatearGrupoSesion($listaGruposActivos[1]);
                }
                return response()->json($payloadPrincipal);
            }
        }

        // Solo respetar una delegación fija si el usuario tiene una asignación explícita activa en BD.
        // Ignorar delegacion_id residuales de localStorage para garantizar que SIEMPRE se trabaje primero TODO Tuxtla Gutiérrez (de cualquier entrega).
        $asignacionActiva = $userId
            ? AsignacionCapturaUsuario::where('user_id', $userId)->where('activo', true)->first()
            : null;
        $delFiltro = ($asignacionActiva && $asignacionActiva->delegacion_id)
            ? Delegaciones::find($asignacionActiva->delegacion_id)
            : null;

        // 2. MODO ÍNDICE LOCAL (tabla indice_archivos_pdfs en captura_irec con reserva atómica FOR UPDATE SKIP LOCKED)
        $indiceLocal = app(IndicePdfLocalService::class);
        if ($indiceLocal->estaActivo()) {
            try {
                $skipIdsSesion = (array) $request->session()->pull('admin_skip_ids_local', []);
                $excluirIdsLocal = array_values(array_filter(array_map('intval', $skipIdsSesion)));

                // Liberar el lock de sesión de archivo de PHP antes de consultar BD para no bloquear descargas/prefetch paralelos del mismo usuario
                if (session()->isStarted()) {
                    session()->save();
                }

                // Sin Cache::lock global: reservarSiguiente() ya garantiza atomicidad por fila con FOR UPDATE SKIP LOCKED + UPDATE condicional
                $reserva = $indiceLocal->reservarSiguiente(
                    (int) $userId,
                    $tipoDoc,
                    $delFiltro,
                    function (\App\Models\IndiceArchivoPdf $pdfBoleta) use ($delFiltro, $enviarAutoInconsistenciaBoleta) {
                        $nomSinExt = preg_replace('/\.pdf$/i', '', (string) $pdfBoleta->nombre);
                        $delAuto = $delFiltro;
                        if (!$delAuto && preg_match('/^(\d{2})[_-]/', $nomSinExt, $mClvAuto)) {
                            $delAuto = Delegaciones::where('clave', $mClvAuto[1])->first();
                        }
                        $enviarAutoInconsistenciaBoleta($pdfBoleta->toArray(), $delAuto);
                    },
                    $excluirIdsLocal
                );

                if (!$reserva || empty($reserva['principal'])) {
                    return response()->json([
                        'ok' => false,
                        'mensaje' => 'No hay archivos PDF disponibles en indice_archivos_pdfs para capturar.',
                    ]);
                }

                $principal = $reserva['principal'];
                $grupoReservado = $reserva['grupo'];
                $autoInconsistenciasCount += (int) ($reserva['auto_inconsistencias'] ?? 0);

                $nombreSinExt = preg_replace('/\.pdf$/i', '', (string) ($principal->nombre ?? 'archivo'));
                $delItem = $delFiltro;
                if (!$delItem && preg_match('/^(\d{2})[_-]/', $nombreSinExt, $mClave)) {
                    $delItem = Delegaciones::where('clave', $mClave[1])->first();
                }
                if (!$delItem && !empty($principal->delegacion)) {
                    $delItem = Delegaciones::whereRaw('LOWER(nombre) = ?', [strtolower(trim((string) $principal->delegacion))])->first();
                }

                $pcActual = $this->obtenerPcActual($request, $usuario);
                $nuevaSesion = null;
                $archivosAsignados = [];

                foreach ($grupoReservado as $idxItem => $pdfRow) {
                    $pId = (int) $pdfRow->id;
                    $pRuta = (string) ($pdfRow->ruta ?: ('stellum:' . $pId));
                    $pRutaHash = hash('sha256', $pRuta);
                    $pNombre = preg_replace('/\.pdf$/i', '', (string) ($pdfRow->nombre ?? 'archivo'));

                    try {
                        $ses = ArchivoSesion::updateOrCreate(
                            ['ruta_hash' => $pRutaHash],
                            [
                                'user_id'        => $userId,
                                'indice_pdf_id'  => $pId,
                                'disco'          => 'indice_archivos_pdfs',
                                'tipo_archivo'   => $tipoDoc,
                                'delegacion_id'  => $delItem?->id,
                                'pc'             => $pcActual,
                                'archivo_nombre' => $pNombre,
                                'ruta_origen'    => $pRuta,
                                'paginas'        => (int) ($pdfRow->paginas ?: 1),
                                'hash_pdf'       => $pdfRow->hash ?: null,
                                'estado'         => 'en_captura',
                                'tomado_en'      => now(),
                                'expira_en'      => now()->addMinutes(15),
                                'completado_en'  => null,
                            ]
                        );
                    } catch (\Throwable $eSes) {
                        continue;
                    }

                    if ($nuevaSesion === null) {
                        $nuevaSesion = $ses;
                    }

                    $archivosAsignados[] = [
                        'sesion_id'      => $ses->id,
                        'indice_pdf_id'  => $pId,
                        'ruta'           => 'stellum:' . $pId,
                        'ruta_origen'    => $pRuta,
                        'nombre'         => $pNombre,
                        'etiqueta_boton' => $extraerEtiqueta($pNombre, count($archivosAsignados) + 1),
                        'paginas'        => (int) ($pdfRow->paginas ?: 1),
                        'hash'           => $pdfRow->hash ?: null,
                        'tipo'           => $pdfRow->tipo ?: $tipoDoc,
                        'clasificacion'  => $pdfRow->clasificacion ?: 'entregable',
                    ];
                }

                if (!$nuevaSesion || empty($archivosAsignados)) {
                    $indiceLocal->liberar($grupoReservado->pluck('id')->all());
                    return response()->json([
                        'ok' => false,
                        'mensaje' => 'No se pudo inicializar la sesión del PDF seleccionado. Intenta nuevamente.',
                    ]);
                }

                return response()->json([
                    'ok'                           => true,
                    'prefetch'                     => $esPrefetch,
                    'fuente'                       => 'local',
                    'lote_id'                      => $nuevaSesion->id,
                    'lote'                         => $nombreSinExt,
                    'delegacion'                   => $delItem ? [
                        'id'     => $delItem->id,
                        'clave'  => str_pad($delItem->clave ?? $delItem->id, 2, '0', STR_PAD_LEFT),
                        'nombre' => $delItem->nombre,
                    ] : null,
                    'tipo_documento'               => $tipoDoc,
                    'archivos'                     => $archivosAsignados,
                    'mismo_hash'                   => count($archivosAsignados) > 1,
                    'auto_inconsistencias_boleta'  => $autoInconsistenciasCount,
                    'fuera_horario'                => false,
                ]);
            } catch (\Throwable $eLocal) {
                \Illuminate\Support\Facades\Log::error('CapturaController::buscarPdf (local) error: ' . $eLocal->getMessage());
                return response()->json([
                    'ok'      => false,
                    'mensaje' => 'Error al buscar el siguiente PDF en el índice local: ' . $eLocal->getMessage(),
                ], 500);
            }
        }

        // 2. Consultar EXCLUSIVAMENTE indice_archivos_pdfs en Stellum (todas las entregas)
        // Orden operativo obligatorio:
        //   1) SIEMPRE primero TODOS los PDFs de Tuxtla Gutiérrez (clave 01_ / delegación Tuxtla Gutiérrez), sea de la entrega que sea.
        //   2) Primero nombres CON datos; los nombres SIN datos (ej. 01_00_00_00_00_00_1992_0514_00.pdf) van al último.
        //   3) Del año más reciente al más antiguo.
        try {
            $bridge = app(StellumBridgeService::class);
            $skipCursorInicial = $request->session()->pull('admin_skip_cursor', null);
            $skipAfterIdInicial = (int) $request->session()->pull('admin_skip_after_id', 0);
            $maxPaginas = 200; // hasta 50,000 registros por fase sin saltar a otra delegación

            $fasesBusqueda = [];
            if ($delFiltro) {
                $claveDel = str_pad((string) ($delFiltro->clave ?? $delFiltro->id), 2, '0', STR_PAD_LEFT);
                $fasesBusqueda[] = ['delegacion' => null, 'q' => "{$claveDel}_", 'es_tuxtla' => ($claveDel === '01'), 'clave_requerida' => $claveDel];
                $fasesBusqueda[] = ['delegacion' => $delFiltro->nombre, 'q' => null, 'es_tuxtla' => ($claveDel === '01'), 'clave_requerida' => $claveDel];
            } else {
                // Prioridad absoluta: TODO Tuxtla Gutiérrez (prefijo 01_, todas las entregas) antes que cualquier otra delegación
                $fasesBusqueda[] = ['delegacion' => null, 'q' => '01_', 'es_tuxtla' => true, 'clave_requerida' => '01'];
                $fasesBusqueda[] = ['delegacion' => 'Tuxtla Gutiérrez', 'q' => null, 'es_tuxtla' => true, 'clave_requerida' => '01'];
                // Solo cuando ya NO quede ningún PDF libre de Tuxtla (01_), pasar al resto de delegaciones
                $fasesBusqueda[] = ['delegacion' => null, 'q' => null, 'es_tuxtla' => false, 'clave_requerida' => null];
            }

            foreach ($fasesBusqueda as $idxFase => $fase) {
                $afterId       = ($idxFase === 0 && is_array($skipCursorInicial)) ? (int) ($skipCursorInicial['id'] ?? 0) : (($idxFase === 0) ? $skipAfterIdInicial : 0);
                $afterSinDatos = ($idxFase === 0 && is_array($skipCursorInicial)) ? ($skipCursorInicial['sin_datos'] ?? null) : null;
                $afterAnio     = ($idxFase === 0 && is_array($skipCursorInicial)) ? ($skipCursorInicial['anio'] ?? null) : null;

                for ($paginaCursor = 0; $paginaCursor < $maxPaginas; $paginaCursor++) {
                    $paramsStellum = [
                        'tipo'          => $tipoDoc,
                        'clasificacion' => 'entregable',
                        'orden'         => 'reciente_sin_datos_al_final',
                        'after_id'      => $afterId,
                        'page'          => $paginaCursor,
                        'limit'         => 250,
                    ];
                    if ($afterSinDatos !== null && $afterAnio !== null) {
                        $paramsStellum['after_sin_datos'] = $afterSinDatos;
                        $paramsStellum['after_anio']      = $afterAnio;
                    }
                    if (!empty($fase['delegacion'])) {
                        $paramsStellum['delegacion'] = $fase['delegacion'];
                    }
                    if (!empty($fase['q'])) {
                        $paramsStellum['q'] = $fase['q'];
                    }

                    $respStellum = $bridge->listarIndice($paramsStellum);

                    if (empty($respStellum['ok'])) {
                        // Nunca saltar a otra delegación (ej. Motozintla) por un error/timeout temporal en la fase de Tuxtla
                        if (!empty($fase['es_tuxtla']) || $idxFase >= count($fasesBusqueda) - 1) {
                            return response()->json([
                                'ok'      => false,
                                'mensaje' => 'No se pudo consultar indice_archivos_pdfs en Stellum: ' . ($respStellum['error'] ?? ('HTTP ' . ($respStellum['status'] ?? 'error'))),
                            ]);
                        }
                        break;
                    }

                    $items = $respStellum['items'] ?? [];
                    if (empty($items)) {
                        break;
                    }

                    // Respaldo de ordenamiento en PHP por si Stellum aún no desplegó el parámetro orden:
                    // 1) Nombres con datos primero (sin_datos = 0), nombres sin datos al último (sin_datos = 1)
                    // 2) Del año más reciente al más antiguo
                    usort($items, function (array $a, array $b): int {
                        $nomA = (string) ($a['nombre'] ?? '');
                        $nomB = (string) ($b['nombre'] ?? '');
                        $sinA = isset($a['sin_datos_nombre'])
                            ? (int) $a['sin_datos_nombre']
                            : (preg_match('/^\d{2}_(?:0+_){4,6}\d{4}_/', $nomA) ? 1 : 0);
                        $sinB = isset($b['sin_datos_nombre'])
                            ? (int) $b['sin_datos_nombre']
                            : (preg_match('/^\d{2}_(?:0+_){4,6}\d{4}_/', $nomB) ? 1 : 0);
                        if ($sinA !== $sinB) {
                            return $sinA <=> $sinB;
                        }
                        $anioA = isset($a['anio_nombre']) ? (int) $a['anio_nombre'] : (preg_match('/_((?:18|19|20)\d{2})_[^_]+_[^_]+(?:\.pdf)?$/i', $nomA, $mA) ? (int) $mA[1] : 0);
                        $anioB = isset($b['anio_nombre']) ? (int) $b['anio_nombre'] : (preg_match('/_((?:18|19|20)\d{2})_[^_]+_[^_]+(?:\.pdf)?$/i', $nomB, $mB) ? (int) $mB[1] : 0);
                        if ($anioA !== $anioB) {
                            return $anioB <=> $anioA;
                        }
                        return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
                    });

                    // Pre-filtrar en bloque (3 consultas indexadas en lugar de 500 consultas N+1 dentro del foreach)
                    $batchIds = [];
                    $batchHashes = [];
                    foreach ($items as $itPre) {
                        if (!empty($itPre['id'])) {
                            $batchIds[] = (int) $itPre['id'];
                        }
                        $hPre = trim((string) ($itPre['hash'] ?? ''));
                        if ($hPre !== '') {
                            $batchHashes[] = $hPre;
                        }
                    }
                    $idsOcupadosSesion = !empty($batchIds)
                        ? ArchivoSesion::whereIn('indice_pdf_id', $batchIds)
                            ->whereIn('estado', ['en_captura', 'completado', 'pospuesto'])
                            ->pluck('indice_pdf_id')
                            ->flip()
                            ->all()
                        : [];
                    $hashesOcupadosSesion = !empty($batchHashes)
                        ? ArchivoSesion::whereIn('hash_pdf', array_unique($batchHashes))
                            ->whereIn('estado', ['en_captura', 'pospuesto'])
                            ->pluck('hash_pdf')
                            ->flip()
                            ->all()
                        : [];
                    $idsOcupadosAuditoria = !empty($batchIds)
                        ? DB::table('auditoria_sellos')
                            ->whereIn('indice_pdf_id', $batchIds)
                            ->where('accion', '!=', 'rotar_pagina')
                            ->pluck('indice_pdf_id')
                            ->flip()
                            ->all()
                        : [];

                    foreach ($items as $item) {
                        $indiceId = isset($item['id']) ? (int) $item['id'] : null;
                        if (!$indiceId) {
                            continue;
                        }
                        $hashItem = trim((string) ($item['hash'] ?? ''));

                        // Descarte instantáneo en memoria O(1) antes de tocar la BD individualmente
                        // (por hash solo se descartan sesiones activas en_captura/pospuesto para no bloquear hermanos huérfanos)
                        if (
                            isset($idsOcupadosSesion[$indiceId]) ||
                            isset($idsOcupadosAuditoria[$indiceId]) ||
                            ($hashItem !== '' && isset($hashesOcupadosSesion[$hashItem]))
                        ) {
                            continue;
                        }

                        $rutaOrigen = (string) ($item['ruta'] ?? ('stellum:' . $indiceId));
                        $rutaHash = hash('sha256', $rutaOrigen);
                        $nombreSinExt = preg_replace('/\.pdf$/i', '', (string) ($item['nombre'] ?? 'archivo'));

                        // Filtro estricto por delegación principal: en las fases de Tuxtla (01_) o delegación asignada,
                        // NUNCA seleccionar un PDF solitario cuyo nombre pertenezca a otra delegación (ej. Motozintla 10_, Huixtla 11_).
                        // (Los hermanos con el mismo hash de otras delegaciones sí se agregan después en $candidatosMismoHash.)
                        $claveReq = $fase['clave_requerida'] ?? null;
                        if ($claveReq !== null && !preg_match('/^' . preg_quote($claveReq, '/') . '[_-]/', $nombreSinExt)) {
                            continue;
                        }

                        // Detección automática de archivos mal nombrados con "N-" (posible boleta de inscripción):
                        // enviarlos directo a inconsistencias sin detener al capturista y seguir buscando el siguiente PDF.
                        if ($esPosibleBoletaN($nombreSinExt)) {
                            $delAuto = $delFiltro;
                            if (!$delAuto && preg_match('/^(\d{2})[_-]/', $nombreSinExt, $mClvAuto)) {
                                $delAuto = Delegaciones::where('clave', $mClvAuto[1])->first();
                            }
                            $enviarAutoInconsistenciaBoleta($item, $delAuto);
                            $autoInconsistenciasCount++;
                            continue;
                        }

                        $verificarOcupado = function () use ($rutaHash, $indiceId, $hashItem, $nombreSinExt): bool {
                            // 1. Bloquear por hash SOLO si otro registro con ese hash está actualmente en_captura o pospuesto
                            //    (evita que dos capturistas trabajen hermanos del mismo hash simultáneamente),
                            //    y bloquear por ruta_hash / indice_pdf_id si ya fue completado.
                            $enSesion = ArchivoSesion::where(function ($q) use ($rutaHash, $indiceId, $hashItem) {
                                    $q->where(function ($qExacto) use ($rutaHash, $indiceId) {
                                        $qExacto->whereIn('estado', ['en_captura', 'completado', 'pospuesto'])
                                            ->where(function ($qId) use ($rutaHash, $indiceId) {
                                                $qId->where('ruta_hash', $rutaHash)
                                                    ->orWhere('indice_pdf_id', $indiceId);
                                            });
                                    });
                                    if ($hashItem !== '') {
                                        $q->orWhere(function ($qHash) use ($hashItem) {
                                            $qHash->whereIn('estado', ['en_captura', 'pospuesto'])
                                                ->where(function ($qH) use ($hashItem) {
                                                    $qH->where('hash_pdf', $hashItem)
                                                       ->orWhere('hash_anterior', $hashItem)
                                                       ->orWhere('hash_nuevo', $hashItem);
                                                });
                                        });
                                    }
                                })
                                ->exists();
                            if ($enSesion) {
                                return true;
                            }
                            // 2. Verificar en auditoria_sellos por archivo exacto (indice_pdf_id / archivo_original),
                            //    sin bloquear por hash para que un hermano huérfano nunca quede bloqueado para siempre.
                            return DB::table('auditoria_sellos')
                                ->where(function ($q) use ($indiceId, $nombreSinExt) {
                                    $q->where('indice_pdf_id', $indiceId)
                                      ->orWhere('archivo_original', $nombreSinExt);
                                })
                                ->where('accion', '!=', 'rotar_pagina')
                                ->exists();
                        };

                        if ($verificarOcupado()) {
                            continue;
                        }

                        // Resolver delegación desde el prefijo del archivo (ej. 01_...) o el campo delegacion de Stellum
                        $delItem = $delFiltro;
                        if (!$delItem && preg_match('/^(\d{2})[_-]/', $nombreSinExt, $mClave)) {
                            $delItem = Delegaciones::where('clave', $mClave[1])->first();
                        }
                        if (!$delItem && !empty($item['delegacion'])) {
                            $delItem = Delegaciones::whereRaw('LOWER(nombre) = ?', [strtolower(trim((string) $item['delegacion']))])->first();
                        }

                        // Consultar hermanos con el mismo hash antes del bloqueo atómico para reservar todo el grupo de una sola vez
                        $hashPdf = $hashItem;
                        $candidatosMismoHash = [];
                        if ($hashPdf !== '') {
                            foreach ($items as $itLocal) {
                                if (strtolower((string) ($itLocal['clasificacion'] ?? 'entregable')) !== 'entregable') {
                                    continue;
                                }
                                $hLocal = trim((string) ($itLocal['hash'] ?? ''));
                                if ($hLocal !== '' && strcasecmp($hLocal, $hashPdf) === 0) {
                                    $candidatosMismoHash[$itLocal['id'] ?? uniqid()] = $itLocal;
                                }
                            }
                            $respHash = $bridge->listarIndice([
                                'tipo'          => $tipoDoc,
                                'clasificacion' => 'entregable',
                                'hash'          => $hashPdf,
                                'limit'         => 100,
                            ]);
                            if (empty($respHash['ok'])) {
                                usleep(300000);
                                $respHash = $bridge->listarIndice([
                                    'tipo'          => $tipoDoc,
                                    'clasificacion' => 'entregable',
                                    'hash'          => $hashPdf,
                                    'limit'         => 100,
                                ]);
                            }
                            if (empty($respHash['ok'])) {
                                // No asignar un grupo de hash incompleto si Stellum no pudo responder sus hermanos
                                \Illuminate\Support\Facades\Log::warning('CapturaController::buscarPdf omitiendo asignación por fallo al consultar hermanos de hash', [
                                    'indice_pdf_id' => $indiceId,
                                    'hash'          => $hashPdf,
                                    'error'         => $respHash['error'] ?? 'desconocido',
                                ]);
                                continue;
                            }
                            if (!empty($respHash['items'])) {
                                foreach ($respHash['items'] as $itRemoto) {
                                    $hRem = trim((string) ($itRemoto['hash'] ?? ''));
                                    if ($hRem !== '' && strcasecmp($hRem, $hashPdf) === 0) {
                                        $candidatosMismoHash[$itRemoto['id'] ?? uniqid()] = $itRemoto;
                                    }
                                }
                            }
                        }

                        try {
                            // Bloqueo atómico para que dos capturistas NUNCA puedan tomar el mismo PDF o el mismo grupo de hash simultáneamente
                            $lock = \Illuminate\Support\Facades\Cache::lock('captura_asignar_pdf_lock', 10);
                            $asignacionExitosa = $lock->block(8, function () use (
                                $verificarOcupado,
                                $userId,
                                $indiceId,
                                $tipoDoc,
                                $delItem,
                                $request,
                                $usuario,
                                $nombreSinExt,
                                $rutaOrigen,
                                $rutaHash,
                                $item,
                                $hashPdf,
                                $candidatosMismoHash,
                                $extraerEtiqueta
                            ) {
                                if ($verificarOcupado()) {
                                    return null;
                                }

                                $nuevaSesion = ArchivoSesion::create([
                                    'user_id'        => $userId,
                                    'indice_pdf_id'  => $indiceId,
                                    'disco'          => 'indice_archivos_pdfs',
                                    'tipo_archivo'   => $tipoDoc,
                                    'delegacion_id'  => $delItem?->id,
                                    'pc'             => $this->obtenerPcActual($request, $usuario),
                                    'archivo_nombre' => $nombreSinExt,
                                    'ruta_origen'    => $rutaOrigen,
                                    'ruta_hash'      => $rutaHash,
                                    'paginas'        => (int) ($item['paginas'] ?? 1),
                                    'hash_pdf'       => $item['hash'] ?? null,
                                    'estado'         => 'en_captura',
                                    'tomado_en'      => now(),
                                    'expira_en'      => now()->addMinutes(15),
                                ]);

                                $archivosAsignados = [[
                                    'sesion_id'      => $nuevaSesion->id,
                                    'indice_pdf_id'  => $indiceId,
                                    'ruta'           => 'stellum:' . $indiceId,
                                    'ruta_origen'    => $rutaOrigen,
                                    'nombre'         => $nombreSinExt,
                                    'etiqueta_boton' => $extraerEtiqueta($nombreSinExt, 1),
                                    'paginas'        => (int) ($item['paginas'] ?? 1),
                                    'hash'           => $item['hash'] ?? null,
                                    'tipo'           => $item['tipo'] ?? $tipoDoc,
                                    'clasificacion'  => $item['clasificacion'] ?? null,
                                ]];

                                if (!empty($candidatosMismoHash)) {
                                    foreach ($candidatosMismoHash as $itDup) {
                                        $dupId = isset($itDup['id']) ? (int) $itDup['id'] : null;
                                        if (!$dupId || $dupId === $indiceId) {
                                            continue;
                                        }
                                        $dupHash = trim((string) ($itDup['hash'] ?? ''));
                                        if ($dupHash === '' || strcasecmp($dupHash, $hashPdf) !== 0) {
                                            continue;
                                        }
                                        $dupRuta = (string) ($itDup['ruta'] ?? ('stellum:' . $dupId));
                                        $dupRutaHash = hash('sha256', $dupRuta);
                                        $dupNombre = preg_replace('/\.pdf$/i', '', (string) ($itDup['nombre'] ?? 'archivo'));
                                        $dupYaTomado = ArchivoSesion::where(function ($q) use ($dupRutaHash, $dupId) {
                                                $q->where('ruta_hash', $dupRutaHash)
                                                  ->orWhere('indice_pdf_id', $dupId);
                                            })
                                            ->whereIn('estado', ['en_captura', 'completado', 'pospuesto'])
                                            ->exists()
                                            || DB::table('auditoria_sellos')
                                                ->where(function ($q) use ($dupId, $dupNombre) {
                                                    $q->where('indice_pdf_id', $dupId)
                                                      ->orWhere('archivo_original', $dupNombre);
                                                })
                                                ->where('accion', '!=', 'rotar_pagina')
                                                ->exists();
                                        if ($dupYaTomado) {
                                            continue;
                                        }
                                        try {
                                            $sesDup = ArchivoSesion::create([
                                                'user_id'        => $userId,
                                                'indice_pdf_id'  => $dupId,
                                                'disco'          => 'indice_archivos_pdfs',
                                                'tipo_archivo'   => $tipoDoc,
                                                'delegacion_id'  => $delItem?->id,
                                                'pc'             => $this->obtenerPcActual($request, $usuario),
                                                'archivo_nombre' => $dupNombre,
                                                'ruta_origen'    => $dupRuta,
                                                'ruta_hash'      => $dupRutaHash,
                                                'paginas'        => (int) ($itDup['paginas'] ?? 1),
                                                'hash_pdf'       => $itDup['hash'] ?? $hashPdf,
                                                'estado'         => 'en_captura',
                                                'tomado_en'      => now(),
                                                'expira_en'      => now()->addMinutes(15),
                                            ]);
                                            $archivosAsignados[] = [
                                                'sesion_id'      => $sesDup->id,
                                                'indice_pdf_id'  => $dupId,
                                                'ruta'           => 'stellum:' . $dupId,
                                                'ruta_origen'    => $dupRuta,
                                                'nombre'         => $dupNombre,
                                                'etiqueta_boton' => $extraerEtiqueta($dupNombre, count($archivosAsignados) + 1),
                                                'paginas'        => (int) ($itDup['paginas'] ?? 1),
                                                'hash'           => $itDup['hash'] ?? $hashPdf,
                                                'tipo'           => $itDup['tipo'] ?? $tipoDoc,
                                                'clasificacion'  => $itDup['clasificacion'] ?? null,
                                            ];
                                        } catch (\Throwable $eDup) {
                                            continue;
                                        }
                                    }
                                }

                                return [
                                    'nuevaSesion'       => $nuevaSesion,
                                    'archivosAsignados' => $archivosAsignados,
                                ];
                            });

                            if (!$asignacionExitosa) {
                                continue;
                            }

                            $nuevaSesion = $asignacionExitosa['nuevaSesion'];
                            $archivosAsignados = $asignacionExitosa['archivosAsignados'];

                            return response()->json([
                                'ok'                           => true,
                                'prefetch'                     => $esPrefetch,
                                'fuente'                       => 'stellum',
                                'lote_id'                      => $nuevaSesion->id,
                                'lote'                         => $nombreSinExt,
                                'delegacion'                   => $delItem ? [
                                    'id'     => $delItem->id,
                                    'clave'  => str_pad($delItem->clave ?? $delItem->id, 2, '0', STR_PAD_LEFT),
                                    'nombre' => $delItem->nombre,
                                ] : null,
                                'archivos'                     => $archivosAsignados,
                                'mismo_hash'                   => count($archivosAsignados) > 1,
                                'total'                        => count($archivosAsignados),
                                'auto_inconsistencias'         => $autoInconsistenciasCount,
                                'auto_inconsistencias_mensaje' => $autoInconsistenciasCount > 0
                                    ? ($autoInconsistenciasCount === 1
                                        ? 'Se envió automáticamente a inconsistencias 1 archivo mal (posible boleta de inscripción). Cargando siguiente PDF...'
                                        : "Se enviaron automáticamente a inconsistencias {$autoInconsistenciasCount} archivos mal (posible boleta de inscripción). Cargando siguiente PDF...")
                                    : null,
                            ]);
                        } catch (\Throwable $e) {
                            // Otro capturista tomó este archivo en el mismo milisegundo; continuar con el siguiente
                            continue;
                        }
                    }

                    if (empty($respStellum['has_more'])) {
                        break;
                    }
                    $afterId = (int) ($respStellum['last_id'] ?? $afterId);
                    if (array_key_exists('last_sin_datos', $respStellum) && $respStellum['last_sin_datos'] !== null) {
                        $afterSinDatos = (int) $respStellum['last_sin_datos'];
                    }
                    if (array_key_exists('last_anio', $respStellum) && $respStellum['last_anio'] !== null) {
                        $afterAnio = (int) $respStellum['last_anio'];
                    }
                }
            }
        } catch (\Throwable $e) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'Error al consultar indice_archivos_pdfs en Stellum: ' . $e->getMessage(),
            ]);
        }

        return response()->json(['ok' => false, 'mensaje' => 'No hay archivos PDF disponibles en indice_archivos_pdfs para capturar.']);
    }

    /**
     * Exclusivo para administrador/superadmin: libera el PDF actual y salta al siguiente en Stellum.
     */
    public function adminSiguientePdf(Request $request)
    {
        $usuario = Auth::user();
        abort_unless($usuario && $usuario->hasAnyRole(['superadmin', 'administrador']), 403, 'Solo administradores.');

        $sesiones = ArchivoSesion::where('user_id', $usuario->id)
            ->where('estado', 'en_captura')
            ->orderBy('id')
            ->get();

        if ($sesiones->isNotEmpty()) {
            $primera = $sesiones->first();
            $hashPrimera = trim((string) $primera->hash_pdf);
            $idsEliminar = $sesiones
                ->filter(fn ($s) => $hashPrimera !== '' ? strcasecmp(trim((string) $s->hash_pdf), $hashPrimera) === 0 : $s->id === $primera->id)
                ->pluck('id');
            $maxIdGrupo = (int) $sesiones->whereIn('id', $idsEliminar)->max('indice_pdf_id');
            $nombreRef  = (string) ($primera->archivo_nombre ?? '');
            $sinDatosRef = preg_match('/^\d{2}_(?:0+_){4,6}\d{4}_/', $nombreRef) ? 1 : 0;
            $anioRef     = preg_match('/_((?:18|19|20)\d{2})_[^_]+_[^_]+(?:\.pdf)?$/i', $nombreRef, $mAnio) ? (int) $mAnio[1] : 0;

            $idsIndiceLiberar = $sesiones->whereIn('id', $idsEliminar)->pluck('indice_pdf_id')->filter()->map(fn ($v) => (int) $v)->values()->all();

            ArchivoSesion::whereIn('id', $idsEliminar)->delete();
            if (!empty($idsIndiceLiberar)) {
                app(IndicePdfLocalService::class)->liberar($idsIndiceLiberar);
                $prevSkip = (array) $request->session()->get('admin_skip_ids_local', []);
                $request->session()->put('admin_skip_ids_local', array_slice(array_values(array_unique(array_merge($prevSkip, $idsIndiceLiberar))), -100));
            }
            if ($maxIdGrupo > 0) {
                $request->session()->put('admin_skip_after_id', $maxIdGrupo);
                $request->session()->put('admin_skip_cursor', [
                    'sin_datos' => $sinDatosRef,
                    'anio'      => $anioRef,
                    'id'        => $maxIdGrupo,
                ]);
            }
        }

        return $this->buscarPdf($request);
    }

    /**
     * Exclusivo para administrador/superadmin: busca en Stellum un grupo de 2+ PDFs entregables
     * con exactamente el mismo hash y los asigna juntos en archivos_sesiones.
     */
    public function adminBuscarMismoHash(Request $request)
    {
        $usuario = Auth::user();
        abort_unless($usuario && $usuario->hasAnyRole(['superadmin', 'administrador']), 403, 'Solo administradores.');

        $tipoDoc = 'sellos';
        $indiceLocal = app(IndicePdfLocalService::class);

        // Excluir hashes que el admin acaba de ver o ya están completados
        $excluirHashes = ArchivoSesion::whereNotNull('hash_pdf')
            ->where('hash_pdf', '!=', '')
            ->where(function ($q) use ($usuario) {
                $q->where('estado', 'completado')
                  ->orWhere('user_id', $usuario->id);
            })
            ->distinct()
            ->limit(50)
            ->pluck('hash_pdf')
            ->all();

        if ($indiceLocal->estaActivo()) {
            $resp = $indiceLocal->grupoMismoHash($tipoDoc, $excluirHashes);
        } else {
            $bridge = app(StellumBridgeService::class);
            $resp = $bridge->buscarGrupoMismoHash($tipoDoc, $excluirHashes);
        }

        if (empty($resp['ok']) || empty($resp['items']) || count($resp['items']) < 2) {
            return response()->json([
                'ok'      => false,
                'mensaje' => $resp['error'] ?? 'No se encontró un grupo de varios PDFs con el mismo hash.',
            ]);
        }

        // Liberar sesiones en_captura anteriores del administrador
        ArchivoSesion::where('user_id', $usuario->id)
            ->where('estado', 'en_captura')
            ->delete();
        if ($indiceLocal->estaActivo()) {
            $indiceLocal->liberarUsuario($usuario->id);
            $idsGrupoAdmin = collect($resp['items'])->pluck('id')->filter()->map(fn ($v) => (int) $v)->all();
            if (!empty($idsGrupoAdmin)) {
                \App\Models\IndiceArchivoPdf::whereIn('id', $idsGrupoAdmin)->where('trabajado', 0)->update([
                    'asignado_a'  => $usuario->id,
                    'asignado_en' => now(),
                ]);
            }
        }

        $extraerEtiqueta = function (string $nombreSinExt, int $orden): string {
            if (preg_match('/_(?:18|19|20)\d{2}_([A-Z0-9]{1,8})(?:_|$)/i', $nombreSinExt, $m)) {
                return strtoupper($m[1]);
            }
            return str_pad((string) $orden, 4, '0', STR_PAD_LEFT);
        };

        $hashGrupo = (string) ($resp['hash'] ?? $resp['items'][0]['hash'] ?? '');
        $archivosAsignados = [];
        $delItem = null;

        foreach ($resp['items'] as $it) {
            $idPdf = isset($it['id']) ? (int) $it['id'] : null;
            $itHash = trim((string) ($it['hash'] ?? ''));
            if (!$idPdf || ($hashGrupo !== '' && strcasecmp($itHash, $hashGrupo) !== 0)) {
                continue;
            }
            $rutaOrg = (string) ($it['ruta'] ?? ('stellum:' . $idPdf));
            $rutaHash = hash('sha256', $rutaOrg);
            $nombreSinExt = preg_replace('/\.pdf$/i', '', (string) ($it['nombre'] ?? 'archivo'));

            if (!$delItem && preg_match('/^(\d{2})[_-]/', $nombreSinExt, $mClave)) {
                $delItem = Delegaciones::where('clave', $mClave[1])->first();
            }
            if (!$delItem && !empty($it['delegacion'])) {
                $delItem = Delegaciones::whereRaw('LOWER(nombre) = ?', [strtolower(trim((string) $it['delegacion']))])->first();
            }

            try {
                // Reusar si no está tomado por otro capturista
                $yaTomadoOtro = ArchivoSesion::where(function ($q) use ($rutaHash, $idPdf) {
                        $q->where('ruta_hash', $rutaHash)->orWhere('indice_pdf_id', $idPdf);
                    })
                    ->whereIn('estado', ['en_captura', 'completado'])
                    ->exists();
                if ($yaTomadoOtro) {
                    continue;
                }

                $ses = ArchivoSesion::create([
                    'user_id'        => $usuario->id,
                    'indice_pdf_id'  => $idPdf,
                    'disco'          => 'indice_archivos_pdfs',
                    'tipo_archivo'   => $tipoDoc,
                    'delegacion_id'  => $delItem?->id,
                    'pc'             => $this->obtenerPcActual($request, $usuario),
                    'archivo_nombre' => $nombreSinExt,
                    'ruta_origen'    => $rutaOrg,
                    'ruta_hash'      => $rutaHash,
                    'paginas'        => (int) ($it['paginas'] ?? 1),
                    'hash_pdf'       => $itHash,
                    'estado'         => 'en_captura',
                    'tomado_en'      => now(),
                    'expira_en'      => now()->addMinutes(15),
                ]);

                $archivosAsignados[] = [
                    'sesion_id'      => $ses->id,
                    'indice_pdf_id'  => $idPdf,
                    'ruta'           => 'stellum:' . $idPdf,
                    'ruta_origen'    => $rutaOrg,
                    'nombre'         => $nombreSinExt,
                    'etiqueta_boton' => $extraerEtiqueta($nombreSinExt, count($archivosAsignados) + 1),
                    'paginas'        => (int) ($it['paginas'] ?? 1),
                    'hash'           => $itHash,
                    'tipo'           => $it['tipo'] ?? $tipoDoc,
                    'clasificacion'  => $it['clasificacion'] ?? 'entregable',
                ];
            } catch (\Throwable $e) {
                continue;
            }
        }

        if (empty($archivosAsignados)) {
            return response()->json(['ok' => false, 'mensaje' => 'Los PDFs de ese grupo ya están ocupados o completados. Intenta de nuevo.']);
        }

        return response()->json([
            'ok'         => true,
            'fuente'     => 'stellum',
            'lote_id'    => $archivosAsignados[0]['sesion_id'],
            'lote'       => $archivosAsignados[0]['nombre'],
            'delegacion' => $delItem ? [
                'id'     => $delItem->id,
                'clave'  => str_pad($delItem->clave ?? $delItem->id, 2, '0', STR_PAD_LEFT),
                'nombre' => $delItem->nombre,
            ] : null,
            'archivos'   => $archivosAsignados,
            'mismo_hash' => count($archivosAsignados) > 1,
            'total'      => count($archivosAsignados),
        ]);
    }

    /**
     * Extrae el número de un nombre de lote (ej. "Lote 25" → 25).
     */
    private function extraerNumeroLote(string $nombre): int
    {
        $limpio = preg_replace('/[^0-9]/', '', strtolower(str_replace('lote', '', $nombre)));
        return $limpio !== '' ? (int) $limpio : 999999;
    }

    /**
     * Resuelve la ruta relativa de la delegación dentro del subdirectorio base (ej. Respaldo_Original),
     * manejando discrepancias de acentos (ej. "TUXTLA GUTIÉRREZ" en BD vs "Tuxtla Gutierrez" en disco)
     * y mayúsculas/minúsculas en el disco de red.
     */
    private function resolverCarpetaDelegacion($storage, string $subcarpetaBase, string $nombreDelegacion): ?string
    {
        $rutaDirecta = $subcarpetaBase . '/' . $nombreDelegacion;
        if (is_dir($storage->path($rutaDirecta))) {
            return $rutaDirecta;
        }

        $rutaFisicaBase = $storage->path($subcarpetaBase);
        if (!is_dir($rutaFisicaBase)) {
            return null;
        }

        $entradas = @scandir($rutaFisicaBase);
        if ($entradas === false) {
            return null;
        }

        $normBuscado = $this->normalizarTextoSinAcentos($nombreDelegacion);

        foreach ($entradas as $entrada) {
            if ($entrada === '.' || $entrada === '..') {
                continue;
            }
            if ($this->normalizarTextoSinAcentos($entrada) === $normBuscado) {
                return $subcarpetaBase . '/' . $entrada;
            }
        }

        return null;
    }

    private function normalizarTextoSinAcentos(string $str): string
    {
        $sinAcentos = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $str);
        return strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $sinAcentos ?: $str));
    }

    // =========================================================
    // SERVIR PDF AL IFRAME
    // =========================================================

    /**
     * Sirve un PDF exclusivamente desde indice_archivos_pdfs vía proxy server-side hacia Stellum
     * (mismo origen para el iframe, sin CORS y sin exponer STELLUM_BRIDGE_TOKEN al navegador).
     */
    /**
     * Sirve un PDF de indice_archivos_pdfs desde el caché local SSD (vía Nginx X-Accel-Redirect en producción
     * con soporte nativo de Range 206, o response()->file() en local), descargándolo en streaming desde Stellum
     * si aún no estaba pre-descargado.
     */
    public function verPdf(Request $request)
    {
        // Liberar bloqueo de sesión inmediatamente para no bloquear otras peticiones del mismo usuario mientras descarga el PDF
        if ($request->hasSession()) {
            $request->session()->save();
        }
        @set_time_limit(180);

        $ruta = (string) $request->query('ruta', '');

        if (str_starts_with($ruta, 'stellum:')) {
            $indiceId = (int) substr($ruta, 8);
            if ($indiceId > 0) {
                $headers = [
                    'Content-Type'                  => 'application/pdf',
                    'Content-Disposition'           => 'inline; filename="documento_' . $indiceId . '.pdf"',
                    'Cache-Control'                 => 'private, max-age=300',
                    'Access-Control-Expose-Headers' => 'X-Pdf-Origen',
                ];

                $forzarStellum = $request->boolean('forzar_stellum');
                $soloVerificarVpn = $request->boolean('verificar_vpn');
                $cache = app(PdfCacheService::class);

                // 0. Vía ultrarrápida (0 ms): si el PDF o un hermano del mismo hash ya está en caché SSD, servirlo directo sin tocar SMB ni BD
                if (!$soloVerificarVpn) {
                    $pathCacheRapido = null;
                    if ($cache->existeEnCache($indiceId)) {
                        $pathCacheRapido = $cache->rutaArchivo($indiceId);
                    } else {
                        $pathCacheRapido = $cache->vincularDesdeHash($indiceId);
                    }
                    if ($pathCacheRapido && is_file($pathCacheRapido)) {
                        $headers['X-Pdf-Origen'] = 'stellum-cache-ssd';
                        if (config('services.stellum_bridge.pdf_cache_xaccel', false)) {
                            $headers['X-Accel-Redirect'] = '/_internal_pdf_cache/' . $indiceId . '.pdf';
                            return response('', 200, $headers);
                        }
                        return response()->file($pathCacheRapido, $headers);
                    }
                }

                // 1. Si este servidor tiene acceso directo por VPN/red (UNC Windows o montaje Linux VPN_PDF_ROOT) a ruta_origen, servirlo directo
                // (salvo que el usuario haya elegido explícitamente volver a Stellum con ?forzar_stellum=1)
                $rutaOrigenLocal = !$forzarStellum
                    ? ArchivoSesion::where('indice_pdf_id', $indiceId)
                        ->whereNotNull('ruta_origen')
                        ->latest('id')
                        ->value('ruta_origen')
                    : null;

                $rutaDirectaEncontrada = null;
                if ($rutaOrigenLocal && !str_starts_with((string) $rutaOrigenLocal, 'stellum:')) {
                    if ($this->rutaUncAccesibleRapida((string) $rutaOrigenLocal) && @is_file($rutaOrigenLocal) && @is_readable($rutaOrigenLocal)) {
                        $rutaDirectaEncontrada = $rutaOrigenLocal;
                    } else {
                        $vpnRoot = rtrim((string) env('VPN_PDF_ROOT', ''), '/\\');
                        if ($vpnRoot !== '') {
                            $rel = preg_replace('#^\\\\\\\\[^\\\\]+\\\\[^\\\\]+\\\\?#', '', (string) $rutaOrigenLocal);
                            $candidataMount = $vpnRoot . DIRECTORY_SEPARATOR . str_replace(['\\', '/'], DIRECTORY_SEPARATOR, ltrim((string) $rel, '\\/'));
                            if (@is_file($candidataMount) && @is_readable($candidataMount)) {
                                $rutaDirectaEncontrada = $candidataMount;
                            }
                        }
                    }
                }

                // Modo de verificación silenciosa desde frontend para saber si el servidor ya tiene acceso directo VPN
                if ($soloVerificarVpn) {
                    return response()->json([
                        'ok'          => true,
                        'vpn_directo' => $rutaDirectaEncontrada !== null,
                    ]);
                }

                if ($rutaDirectaEncontrada !== null) {
                    $headers['X-Pdf-Origen'] = 'vpn-servidor';
                    return response()->file($rutaDirectaEncontrada, $headers);
                }

                $timeout = max(30, (int) config('services.stellum_bridge.pdf_download_timeout', 240));
                @set_time_limit($timeout + 30);

                $res = $cache->asegurarEnCache($indiceId, $timeout);

                if (!$res['ok'] || empty($res['path'])) {
                    $status = (int) ($res['status'] ?? 502);
                    if ($status === 404) {
                        abort(404, 'PDF no encontrado en Stellum.');
                    }
                    if ($status === 504) {
                        abort(504, 'Tiempo de espera agotado al obtener el PDF desde Stellum.');
                    }
                    abort(502, 'No se pudo obtener el PDF desde Stellum.');
                }

                $headers['X-Pdf-Origen'] = !empty($res['cached']) ? 'stellum-cache-ssd' : 'stellum-remoto';

                if (config('services.stellum_bridge.pdf_cache_xaccel', false)) {
                    $headers['X-Accel-Redirect'] = '/_internal_pdf_cache/' . $indiceId . '.pdf';

                    return response('', 200, $headers);
                }

                return response()->file($res['path'], $headers);
            }
        }

        abort(404, 'Solo se permiten archivos provenientes de indice_archivos_pdfs (Stellum).');
    }

    // =========================================================
    // FLUJO SOLO-BD (NUNCA RENOMBRA NI MUEVE ARCHIVOS FÍSICOS)
    // =========================================================

    /**
     * Registra en BD la acción de captura (validado, renombrado, duplicar, inconsistencia),
     * verifica colisiones en indice_archivos_pdfs (Stellum) y calcula ruta_propuesta.
     */
    private function registrarAccionSoloBd(Request $request, string $modo): \Illuminate\Http\JsonResponse
    {
        $usuario = Auth::user();

        // =========================================================================
        // GUARDADO EN MODO MUESTREO (ROL CALIDAD) — 100% EN BD
        // Si coincide el nombre anterior (archivo_capturado) y el nuevo -> 'validado' (correcto)
        // Si no coinciden -> 'renombrado' (error de muestreo + marca revisar=1 en auditoria_sellos)
        // =========================================================================
        $esRolCalidad = $usuario && $usuario->hasRole('Calidad') && !$usuario->hasRole('Captura');
        $muestreoItemId = $request->input('muestreo_item_id') ? (int) $request->input('muestreo_item_id') : null;
        if ($esRolCalidad || $muestreoItemId || $request->input('modo_operacion') === 'muestreo') {
            $itemMuestreo = $muestreoItemId
                ? ArchivoMuestreo::with('controlMuestreo')->find($muestreoItemId)
                : ArchivoMuestreo::with('controlMuestreo')
                    ->where('calidad_user_id', $usuario?->id)
                    ->where('estado', 'en_captura')
                    ->latest('id')
                    ->first();

            if ($itemMuestreo) {
                $capturadoAnterior = preg_replace('/\.pdf$/i', '', trim((string) $itemMuestreo->archivo_capturado));
                $nuevoReq = trim((string) ($request->input('nuevo_nombre') ?: $request->input('archivo_nuevo') ?: $capturadoAnterior));
                $nuevoMuestreo = preg_replace('/\.pdf$/i', '', $nuevoReq);

                $coincide = strcasecmp($capturadoAnterior, $nuevoMuestreo) === 0;
                $accionMuestreo = $coincide ? 'validado' : 'renombrado';

                DB::transaction(function () use ($itemMuestreo, $usuario, $nuevoMuestreo, $accionMuestreo, $coincide, $capturadoAnterior) {
                    $itemMuestreo->update([
                        'archivo_muestreo' => $nuevoMuestreo,
                        'accion_muestreo'  => $accionMuestreo,
                        'calidad_user_id'  => $usuario?->id,
                        'estado'           => 'completado',
                        'es_correcto'      => $coincide,
                        'detalles'         => $coincide
                            ? 'Muestreo de Calidad: Validado (coincide con la captura).'
                            : "Muestreo de Calidad: Renombrado / Error detectado (Capturista: {$capturadoAnterior} | Calidad: {$nuevoMuestreo}).",
                        'completado_en'    => now(),
                    ]);

                    // Si no coincide (renombrado en muestreo), es un error que debe revisarse en auditoria_sellos
                    if (!$coincide && $itemMuestreo->auditoria_sello_id) {
                        $selloRow = DB::table('auditoria_sellos')->where('id', $itemMuestreo->auditoria_sello_id)->first();
                        if ($selloRow) {
                            $detActual = trim((string) $selloRow->detalles);
                            $notaMuestreo = "[ERROR EN MUESTREO CALIDAD: Capturista capturó '{$capturadoAnterior}', Calidad capturó '{$nuevoMuestreo}'. Marcado para revisión]";
                            DB::table('auditoria_sellos')
                                ->where('id', $itemMuestreo->auditoria_sello_id)
                                ->update([
                                    'revisar'           => true,
                                    'decision_revision' => 'pendiente',
                                    'detalles'          => trim($detActual . ' ' . $notaMuestreo),
                                    'updated_at'        => now(),
                                ]);
                        }
                    }

                    // Actualizar contadores y dictamen del ControlMuestreo
                    $ctrl = $itemMuestreo->controlMuestreo;
                    if ($ctrl) {
                        $revisados = ArchivoMuestreo::where('control_muestreo_id', $ctrl->id)
                            ->where('estado', 'completado')
                            ->count();
                        $errores = ArchivoMuestreo::where('control_muestreo_id', $ctrl->id)
                            ->where('estado', 'completado')
                            ->where('es_correcto', false)
                            ->count();

                        $nuevoEstadoCtrl = 'en_proceso';
                        if ($revisados >= $ctrl->muestra) {
                            $nuevoEstadoCtrl = ($errores > $ctrl->errores_permitidos) ? 'rechazado' : 'aprobado';
                        }

                        $ctrl->update([
                            'revisados'          => $revisados,
                            'errores_detectados' => $errores,
                            'estado'             => $nuevoEstadoCtrl,
                        ]);
                    }
                });

                return response()->json([
                    'ok'          => true,
                    'modo'        => 'muestreo',
                    'accion'      => $accionMuestreo,
                    'es_correcto' => $coincide,
                    'revisar'     => !$coincide,
                    'mensaje'     => $coincide
                        ? 'Muestreo registrado como VALIDADO.'
                        : 'Discrepancia registrada como RENOMBRADO en muestreo y enviada a revisión.',
                ]);
            }
        }

        $asignacion = AsignacionCapturaUsuario::where('user_id', $usuario?->id)->where('activo', true)->first();

        // Recuperar la sesión individual activa del archivo (fuente de verdad de ruta_origen, paginas, hash e indice_pdf_id)
        $sesionIdReq = $request->input('sesion_id') ? (int) $request->input('sesion_id') : null;
        $indicePdfReq = $request->input('indice_pdf_id') ? (int) $request->input('indice_pdf_id') : null;
        if (!$indicePdfReq) {
            $rutaTmp = trim((string) ($request->input('ruta_origen') ?: $request->input('ruta_original') ?: $request->input('ruta_archivo') ?: ''));
            if (str_starts_with($rutaTmp, 'stellum:')) {
                $indicePdfReq = (int) substr($rutaTmp, 8);
            }
        }
        $sesionActiva = null;
        if ($sesionIdReq) {
            $sesionActiva = ArchivoSesion::where('id', $sesionIdReq)
                ->when($usuario, fn ($q) => $q->where('user_id', $usuario->id))
                ->first();
        }
        if (!$sesionActiva && $indicePdfReq && $usuario) {
            $sesionActiva = ArchivoSesion::where('user_id', $usuario->id)
                ->where('indice_pdf_id', $indicePdfReq)
                ->where('estado', 'en_captura')
                ->orderBy('id', 'asc')
                ->first();
        }
        if (!$sesionActiva && $usuario) {
            // Orden ASC (el más antiguo = PDF #1 activo; nunca latest('id') porque cerraría el PDF #2 precargado)
            $sesionActiva = ArchivoSesion::where('user_id', $usuario->id)
                ->where('estado', 'en_captura')
                ->orderBy('id', 'asc')
                ->first();
        }

        // Validación de horario laboral en backend (permite guardar el último archivo en_captura si acaba de terminar el turno)
        $evalHorario = $this->evaluarHorarioUsuario($usuario, true, $sesionActiva);
        if (!$evalHorario['permitido']) {
            return response()->json([
                'ok'            => false,
                'fuera_horario' => true,
                'mensaje'       => $evalHorario['mensaje'],
            ], 403);
        }

        $tipoDocumento = strtolower((string) ($request->input('tipo_documento') ?: ($sesionActiva?->tipo_archivo ?: ($asignacion?->tipo_documento ?? 'sellos'))));
        if (!in_array($tipoDocumento, ['registros', 'sellos', 'notarias', 'catastro'])) {
            $tipoDocumento = 'sellos';
        }

        // Resolver ruta_origen real (nunca guardar "stellum:ID" como ruta ni como nombre de archivo)
        $rutaReq = trim((string) ($request->input('ruta_origen') ?: $request->input('ruta_original') ?: $request->input('ruta_archivo') ?: ''));
        $indiceDesdeRuta = str_starts_with($rutaReq, 'stellum:') ? (int) substr($rutaReq, 8) : null;

        $rutaOrigen = ($rutaReq !== '' && !str_starts_with($rutaReq, 'stellum:'))
            ? $rutaReq
            : (string) ($sesionActiva?->ruta_origen ?? '');

        $indicePdfId = $request->input('indice_pdf_id')
            ? (int) $request->input('indice_pdf_id')
            : ($sesionActiva?->indice_pdf_id ?: $indiceDesdeRuta);

        $archivoOriginalReq = trim((string) $request->input('archivo_original', ''));
        if ($archivoOriginalReq !== '' && !str_starts_with($archivoOriginalReq, 'stellum:')) {
            $archivoOriginal = $archivoOriginalReq;
        } elseif (!empty($sesionActiva?->archivo_nombre)) {
            $archivoOriginal = (string) $sesionActiva->archivo_nombre;
        } else {
            $archivoOriginal = pathinfo(str_replace('\\', '/', $rutaOrigen), PATHINFO_FILENAME);
        }

        $archivoNuevoReq = trim((string) ($request->input('nuevo_nombre') ?: $request->input('archivo_nuevo') ?: ''));
        $archivoNuevo = ($archivoNuevoReq !== '' && !str_starts_with($archivoNuevoReq, 'stellum:'))
            ? $archivoNuevoReq
            : $archivoOriginal;

        $archivoOriginalLimpio = preg_replace('/\.pdf$/i', '', trim($archivoOriginal));
        $archivoNuevoLimpio    = preg_replace('/\.pdf$/i', '', trim($archivoNuevo));

        // Determinar acción exacta:
        // Se considera VALIDADO (no renombrado) cuando coincide exactamente o solo difiere por equivalencias válidas:
        // 1) Diferencia de ceros a la izquierda en el campo 3 (Libro)
        // 2) Tomo original 'AUXILIAR' capturado como '00' (campo 4)
        // 3) Fraccionamiento original 'FRACCIONAMIENTOS_Y_COLONIAS' reemplazado automáticamente por el catálogo según Libro (campo 6)
        $notaEquivalenciaValidado = null;
        $esEquivalenteValidado = false;
        if (strcasecmp($archivoOriginalLimpio, $archivoNuevoLimpio) !== 0) {
            $pOrig = $this->extraerSegmentosNombreSellos($archivoOriginalLimpio);
            $pNuev = $this->extraerSegmentosNombreSellos($archivoNuevoLimpio);
            if ($pOrig && $pNuev && count($pOrig) === 9 && count($pNuev) === 9) {
                $notasEq = [];
                $todosEquivalentes = true;
                for ($idxSeg = 0; $idxSeg < 9; $idxSeg++) {
                    $segO = trim((string) $pOrig[$idxSeg]);
                    $segN = trim((string) $pNuev[$idxSeg]);
                    if (strcasecmp($segO, $segN) === 0) {
                        continue;
                    }
                    // Bloque 3 (Libro): diferencia de ceros a la izquierda
                    if ($idxSeg === 2 && ctype_digit($segO) && ctype_digit($segN) && (int) $segO === (int) $segN) {
                        $notasEq[] = "Validado por diferencia de ceros (0) en el campo Libro ({$segO} -> {$segN}).";
                        continue;
                    }
                    // Bloque 4 (Tomo): AUXILIAR / AUXILIAR_* -> 00
                    if ($idxSeg === 3 && (strcasecmp($segO, 'AUXILIAR') === 0 || str_starts_with(strtoupper($segO), 'AUXILIAR_')) && $segN === '00') {
                        $notasEq[] = "Validado por equivalencia en Tomo ({$segO} -> 00).";
                        continue;
                    }
                    // Bloque 6 (Fraccionamiento): FRACCIONAMIENTOS_Y_COLONIAS -> catálogo fraccionamientos_y_colonias según Libro
                    if ($idxSeg === 5 && strcasecmp($segO, 'FRACCIONAMIENTOS_Y_COLONIAS') === 0 && ctype_digit((string) $pNuev[2])) {
                        $numLibro = (int) $pNuev[2];
                        $rowFracc = $numLibro > 0 ? FraccionamientoColonia::find($numLibro) : null;
                        if ($rowFracc) {
                            $fraccEsperado = $this->normalizarNombreFraccionamiento((string) $rowFracc->nombre);
                            if ($fraccEsperado !== '' && strcasecmp($segN, $fraccEsperado) === 0) {
                                $notasEq[] = "Validado por asignación automática de Fraccionamiento según Libro ({$segO} -> {$segN}).";
                                continue;
                            }
                        }
                    }
                    $todosEquivalentes = false;
                    break;
                }
                if ($todosEquivalentes) {
                    $esEquivalenteValidado = true;
                    $notaEquivalenciaValidado = implode(' ', $notasEq);
                }
            }
        }

        $esSelloAgregado = ($modo === 'agregar_sello');
        if ($modo === 'inconsistencia') {
            $accion = 'inconsistencia';
        } elseif ($modo === 'mover_libros') {
            $accion = 'mover_libros';
        } elseif ($modo === 'eliminar') {
            $accion = 'eliminar';
        } elseif ($modo === 'duplicar') {
            $accion = 'duplicar';
        } elseif ($esSelloAgregado) {
            $accion = 'renombrado';
        } else {
            $accion = (strcasecmp($archivoOriginalLimpio, $archivoNuevoLimpio) === 0 || $esEquivalenteValidado)
                ? 'validado'
                : 'renombrado';
        }

        $delegacionId = $request->input('delegacion_id') ?: $sesionActiva?->delegacion_id ?: $asignacion?->delegacion_id;
        $delegacionObj = $delegacionId ? Delegaciones::find($delegacionId) : null;
        $delegacionNombre = $delegacionObj?->nombre ?? 'GENERAL';
        $tipoSello = $request->input('tipo_sello') ?: $asignacion?->tipo_sello;

        // Extraer carpeta/lote real desde ruta_origen si no viene explícito o si venía igual al nombre de archivo
        $carpetaPadre = $rutaOrigen !== '' ? basename(dirname(str_replace('\\', '/', $rutaOrigen))) : '';
        $loteReq = trim((string) ($request->input('nombre_lote') ?: $request->input('lote') ?: ''));
        $lote = ($carpetaPadre !== '' && $carpetaPadre !== '.' && $carpetaPadre !== '/')
            ? $carpetaPadre
            : ($loteReq !== '' ? $loteReq : 'LOTE_GENERAL');

        $directorio = $request->input('directorio') ?: $request->input('disco') ?: ($sesionActiva?->disco ?: $delegacionNombre);
        $paginas = $request->filled('paginas') && (int) $request->input('paginas') > 0
            ? (int) $request->input('paginas')
            : (int) ($sesionActiva?->paginas ?: 1);
        $hashAnteriorPdf = trim((string) $request->input('hash_anterior', '')) ?: ($sesionActiva?->hash_anterior ?: null);
        $hashNuevoPdf    = trim((string) $request->input('hash_nuevo', '')) ?: ($sesionActiva?->hash_nuevo ?: null);
        $hashPdf         = $hashNuevoPdf ?: (trim((string) $request->input('hash', '')) ?: ($sesionActiva?->hash_pdf ?: null));

        // Catálogo de inconsistencias (soporte para 1 o múltiples códigos)
        $codigoInconsistencia = null;
        $codigosInconsistencia = [];
        $catalogoInconsistenciaMap = [];
        $estadoInconsistencia = null;
        $comentarioInconsistencia = null;
        $detallesBase = (string) $request->input('detalles', '');

        if ($accion === 'inconsistencia') {
            $rawCodigos = $request->input('inconsistencia_codigos');
            if (is_array($rawCodigos) && !empty($rawCodigos)) {
                foreach ($rawCodigos as $rc) {
                    $cNorm = strtoupper(trim((string) $rc));
                    if ($cNorm !== '' && !in_array($cNorm, $codigosInconsistencia, true)) {
                        $codigosInconsistencia[] = $cNorm;
                    }
                }
            }
            if (empty($codigosInconsistencia)) {
                $uno = strtoupper(trim((string) $request->input('inconsistencia_codigo', 'R01')));
                if ($uno !== '') {
                    $codigosInconsistencia[] = $uno;
                }
            }

            $catsInc = CatalogoInconsistencia::whereIn('codigo', $codigosInconsistencia)->get()->keyBy('codigo');
            // Código principal en auditoria_sellos: priorizar uno de indexacion si hay mezcla, si no el primero
            $codigoInconsistencia = $codigosInconsistencia[0] ?? 'R01';
            foreach ($codigosInconsistencia as $codCheck) {
                $catObj = $catsInc->get($codCheck);
                $catalogoInconsistenciaMap[$codCheck] = $catObj;
                if ($catObj && $catObj->tipo === 'indexacion') {
                    $codigoInconsistencia = $codCheck;
                    break;
                }
            }

            $estadoInconsistencia = 'pendiente';
            $comentarioRaw = trim((string) $request->input('inconsistencia_comentario', ''));
            $comentarioInconsistencia = $comentarioRaw !== '' ? $comentarioRaw : null;

            $partesDetalle = [];
            foreach ($codigosInconsistencia as $codItem) {
                $catItem = $catsInc->get($codItem);
                if ($catItem) {
                    $partesDetalle[] = "{$catItem->codigo}: {$catItem->motivo_rechazo}";
                } else {
                    $partesDetalle[] = $codItem;
                }
            }
            if (!empty($partesDetalle)) {
                $catPrincipal = $catsInc->get($codigoInconsistencia);
                $detallesBase = trim(
                    implode(' + ', $partesDetalle)
                    . ($catPrincipal && !empty($catPrincipal->accion_correctiva) ? " | Acción: {$catPrincipal->accion_correctiva}" : '')
                    . ($comentarioInconsistencia ? " | Nota: {$comentarioInconsistencia}" : '')
                );
            }
        }

        if ($accion === 'mover_libros' && $detallesBase === '') {
            $detallesBase = 'Marcado para mover a Libros (solo registro en BD, sin movimiento físico).';
        }
        if ($accion === 'eliminar' && $detallesBase === '') {
            $detallesBase = 'Marcado como eliminar con autorización (solo registro en BD, sin eliminar archivo físico).';
        }

        if ($esSelloAgregado && $detallesBase === '') {
            $detallesBase = 'Sello adicional agregado desde el mismo PDF.';
        }
        if ($notaEquivalenciaValidado && $accion !== 'inconsistencia') {
            $detallesBase = $notaEquivalenciaValidado;
        }

        // Verificar existencia en indice_archivos_pdfs (Stellum) para detectar colisión en entregables
        $revisar = false;
        $archivoColisionId = null;
        $rutaColision = null;
        $decisionRevision = null;
        $motivosRevision = [];

        $indiceLocal = app(IndicePdfLocalService::class);
        $usarIndiceLocal = $indiceLocal->estaActivo();

        if ($archivoNuevoLimpio !== '' && !in_array($accion, ['mover_libros', 'eliminar'], true)) {
            // Cuando se agrega un sello nuevo ($esSelloAgregado), no excluir el indice_pdf_id actual para verificar toda la tabla indice_archivos_pdfs
            $idExcluir = $esSelloAgregado ? null : $indicePdfId;
            if ($usarIndiceLocal) {
                $check = $indiceLocal->existeNombre($archivoNuevoLimpio, $tipoDocumento, $idExcluir);
            } else {
                $bridge = app(StellumBridgeService::class);
                $check = $bridge->verificarExistenciaEnEntregables($archivoNuevoLimpio, $tipoDocumento, $idExcluir);
            }
            if (!empty($check['existe']) && !empty($check['coincidencia'])) {
                $col = $check['coincidencia'];
                $revisar = true;
                $archivoColisionId = $col['id'] ?? null;
                $rutaColision = $col['ruta'] ?? null;
                $decisionRevision = 'pendiente';
                $avisoColision = $esSelloAgregado
                    ? "Enviado a revisión porque al agregar el sello ya existe un PDF con el nombre '{$archivoNuevoLimpio}' en indice_archivos_pdfs (ID: {$archivoColisionId}, Ruta: {$rutaColision})."
                    : "El archivo ya se encuentra en los entregables (ID: {$archivoColisionId}, Ruta: {$rutaColision}).";
                $motivosRevision[] = $avisoColision;
                $detallesBase = trim($detallesBase . ' ' . $avisoColision);
            }
        }

        // Regla de mismo hash / sello agregado: si el PDF pertenece a un grupo con el mismo hash (o es un sello agregado sobre el mismo PDF)
        // y la sección capturada es > 01, marcar internamente para revisión en BD.
        if (in_array($accion, ['validado', 'renombrado'], true) && ($hashPdf || $esSelloAgregado)) {
            $esGrupoMismoHash = $esSelloAgregado
                || $request->boolean('mismo_hash')
                || ($hashPdf && ($usarIndiceLocal
                    ? $indiceLocal->hermanosPorHash($hashPdf, $tipoDocumento)->count() > 1
                    : ArchivoSesion::where('hash_pdf', $hashPdf)->count() > 1));
            if ($esGrupoMismoHash) {
                $partesNombre = explode('_', str_replace('-', '_', $archivoNuevoLimpio ?: $archivoOriginalLimpio));
                $seccionStr = isset($partesNombre[1]) ? trim($partesNombre[1]) : '';
                if ($seccionStr !== '' && is_numeric($seccionStr) && (int) $seccionStr > 1) {
                    $revisar = true;
                    $decisionRevision = 'pendiente';
                }
            }
        }

        // Calcular ruta_propuesta conservando la ruta de entregables (null si es mover_libros o eliminar)
        $rutaPropuesta = in_array($accion, ['mover_libros', 'eliminar'], true)
            ? null
            : RutaPropuestaService::generar($tipoDocumento, [
                'ruta_origen'           => $rutaOrigen,
                'delegacion'            => $delegacionNombre,
                'tipo_sello'            => $tipoSello ?: 'GENERAL',
                'lote'                  => $lote,
                'directorio'            => $directorio,
                'inconsistencia_codigo' => $codigoInconsistencia,
                'archivo_original'      => $archivoOriginalLimpio,
                'archivo_nuevo'         => $archivoNuevoLimpio,
            ], $accion);

        $tabla = match ($tipoDocumento) {
            'sellos'   => 'auditoria_sellos',
            'notarias' => 'auditoria_notarias',
            'catastro' => 'auditoria_catastro',
            default    => 'auditoria_registros',
        };

        $segs = ($sesionActiva && $sesionActiva->tomado_en)
            ? (int) max(0, round($sesionActiva->tomado_en->diffInSeconds(now(), false)))
            : null;

        $registro = [
            'fecha_hora'                => now()->format('Y-m-d H:i:s'),
            'turno'                     => $usuario?->turnoRelacion?->nombre ?? $usuario?->turno ?? 'Matutino',
            'user_id'                   => $usuario?->id,
            'categoria'                 => 'Captura',
            'pc'                        => $this->obtenerPcActual($request, $usuario),
            'directorio'                => $directorio,
            'lote'                      => $lote,
            'accion'                    => $accion,
            'archivo_original'          => $archivoOriginalLimpio,
            'archivo_nuevo'             => $archivoNuevoLimpio,
            'ruta'                      => $rutaOrigen,
            'ruta_origen'               => $rutaOrigen,
            'ruta_propuesta'            => $rutaPropuesta,
            'ruta_destino'              => null,
            'hash'                      => $hashPdf,
            'archivo_danado'            => false,
            'indice_pdf_id'             => $indicePdfId,
            'revisar'                   => $revisar,
            'archivo_colision_id'       => $archivoColisionId,
            'ruta_colision'             => $rutaColision,
            'decision_revision'         => $decisionRevision,
            'inconsistencia_codigo'     => $codigoInconsistencia,
            'inconsistencia_estado'     => $estadoInconsistencia,
            'inconsistencia_comentario' => $comentarioInconsistencia,
            'estado_aplicacion'         => 'pendiente',
            'detalles'                  => $detallesBase ?: null,
            'paginas'                   => $paginas,
            'tiempo_captura'            => $segs,
            'created_at'                => now(),
            'updated_at'                => now(),
        ];

        if (in_array($tipoDocumento, ['registros', 'sellos'])) {
            $registro['delegacion_id'] = $delegacionId;
        }
        if ($tipoDocumento === 'sellos') {
            $registro['tipo_sello']    = $tipoSello;
            $registro['hash_anterior'] = $hashAnteriorPdf ?: $hashPdf;
            $registro['hash_nuevo']    = $hashNuevoPdf ?: $hashPdf;
        }

        // Si el archivo ya tenía un registro previo en esta sesión (por ejemplo 'rotar_pagina' o una re-captura
        // de un sello con palomita dentro del mismo grupo de hash o un sello agregado re-capturado), actualizarlo en sitio.
        $rowRotacionPrevia = null;
        $auditoriaIdReq = $request->input('auditoria_id') ? (int) $request->input('auditoria_id') : null;
        if ($tabla === 'auditoria_sellos' && $auditoriaIdReq) {
            $rowRotacionPrevia = DB::table('auditoria_sellos')
                ->where('id', $auditoriaIdReq)
                ->when($usuario, fn ($q) => $q->where('user_id', $usuario->id))
                ->first();
        }
        if (!$rowRotacionPrevia && $tabla === 'auditoria_sellos' && !$esSelloAgregado) {
            // Actualizar en sitio únicamente un registro intermedio de 'rotar_pagina' (nunca sobreescribir un sello adicional ni otra captura ya guardada)
            $rowRotacionPrevia = DB::table('auditoria_sellos')
                ->when($usuario, fn ($q) => $q->where('user_id', $usuario->id))
                ->where('accion', 'rotar_pagina')
                ->where(function ($q) use ($indicePdfId, $archivoOriginalLimpio) {
                    if ($indicePdfId) {
                        $q->where('indice_pdf_id', $indicePdfId);
                    } else {
                        $q->where('archivo_original', $archivoOriginalLimpio);
                    }
                })
                ->orderByDesc('id')
                ->first();
        }

        if ($rowRotacionPrevia) {
            $registro['hash_anterior'] = $rowRotacionPrevia->hash_anterior ?: ($registro['hash_anterior'] ?? $hashPdf);
            $registro['hash_nuevo']    = $rowRotacionPrevia->hash_nuevo ?: ($registro['hash_nuevo'] ?? $hashPdf);
            $registro['hash']          = $registro['hash_nuevo'] ?: $hashPdf;
            if (!empty($rowRotacionPrevia->detalles) && !str_contains((string) $registro['detalles'], 'rotada')) {
                $registro['detalles'] = trim(($registro['detalles'] ? $registro['detalles'] . ' | ' : '') . $rowRotacionPrevia->detalles);
            }
            unset($registro['created_at']);
            DB::table($tabla)->where('id', $rowRotacionPrevia->id)->update($registro);
            $auditoriaId = (int) $rowRotacionPrevia->id;
        } else {
            $auditoriaId = DB::table($tabla)->insertGetId($registro);
        }

        // Guardar todas las inconsistencias seleccionadas en la tabla hija inconsistencias_sellos
        if ($accion === 'inconsistencia' && $tabla === 'auditoria_sellos' && !empty($codigosInconsistencia) && Schema::hasTable('inconsistencias_sellos')) {
            foreach ($codigosInconsistencia as $codItem) {
                $catItem = $catalogoInconsistenciaMap[$codItem] ?? CatalogoInconsistencia::where('codigo', $codItem)->first();
                $tipoItem = ($catItem && $catItem->tipo === 'indexacion') ? 'indexacion' : 'imagenes';
                InconsistenciasSellos::updateOrCreate(
                    [
                        'auditoria_sello_id' => $auditoriaId,
                        'codigo'             => $codItem,
                    ],
                    [
                        'tipo'       => $tipoItem,
                        'estado'     => $estadoInconsistencia ?: 'pendiente',
                        'comentario' => $comentarioInconsistencia,
                    ]
                );
            }
        }

        // Cerrar la sesión individual del archivo actual y registrar tiempo real de captura
        // (si es un sello agregado y aún quedan otros registros pendientes en el mismo PDF, mantener la sesión abierta)
        $mantenerSesionAbierta = $esSelloAgregado && $request->boolean('quedan_pendientes_en_pdf');
        if ($accion !== 'duplicar' && !$mantenerSesionAbierta) {
            if ($usarIndiceLocal) {
                // Marcar como trabajado en el índice local y liberar la fila de archivos_sesiones
                $idsMarcarTrabajado = [];
                if ($indicePdfId) {
                    $idsMarcarTrabajado[] = (int) $indicePdfId;
                }
                if ($sesionActiva && $sesionActiva->indice_pdf_id) {
                    $idsMarcarTrabajado[] = (int) $sesionActiva->indice_pdf_id;
                }
                if (!empty($idsMarcarTrabajado)) {
                    $indiceLocal->marcarTrabajado($idsMarcarTrabajado, $usuario?->id);
                }

                if ($sesionActiva && $sesionActiva->estado === 'en_captura') {
                    $sesionActiva->delete();
                }
                if ($usuario && $indicePdfId) {
                    ArchivoSesion::where('user_id', $usuario->id)
                        ->where('indice_pdf_id', $indicePdfId)
                        ->where('estado', 'en_captura')
                        ->delete();
                }
            } else {
                if ($sesionActiva && $sesionActiva->estado === 'en_captura') {
                    $sesionActiva->update([
                        'estado'          => 'completado',
                        'completado_en'   => now(),
                        'tiempo_segundos' => $segs,
                    ]);
                }
                // Garantizar que no quede ninguna otra sesión huérfana en_captura del mismo indice_pdf_id para este usuario
                if ($usuario && $indicePdfId) {
                    ArchivoSesion::where('user_id', $usuario->id)
                        ->where('indice_pdf_id', $indicePdfId)
                        ->where('estado', 'en_captura')
                        ->update([
                            'estado'          => 'completado',
                            'completado_en'   => now(),
                            'tiempo_segundos' => $segs,
                        ]);
                }
            }
        }

        // Criterio 02/12/2026: cuando el capturista elige 1 de las copias de un grupo con mismo hash
        // (al validar, renombrar o reportar inconsistencia), el otro hermano pendiente en_captura
        // se marca automáticamente como 'eliminar' con el comentario de criterio y se cierra el lote.
        $hermanosEliminadosCriterio = [];
        if (!$esSelloAgregado && $usuario && $hashPdf !== '' && in_array($accion, ['validado', 'renombrado', 'inconsistencia'], true)) {
            $hermanosPendientes = ArchivoSesion::where('user_id', $usuario->id)
                ->where('estado', 'en_captura')
                ->where(function ($q) use ($hashPdf) {
                    $q->where('hash_pdf', $hashPdf)
                      ->orWhere('hash_anterior', $hashPdf)
                      ->orWhere('hash_nuevo', $hashPdf);
                })
                ->when($sesionActiva, fn ($q) => $q->where('id', '!=', $sesionActiva->id))
                ->when($indicePdfId, fn ($q) => $q->where(function ($qi) use ($indicePdfId) {
                    $qi->whereNull('indice_pdf_id')
                       ->orWhere('indice_pdf_id', '!=', $indicePdfId);
                }))
                ->orderBy('id')
                ->get();

            foreach ($hermanosPendientes as $hermano) {
                $hIndiceId = $hermano->indice_pdf_id ? (int) $hermano->indice_pdf_id : null;
                $hNombreLimpio = preg_replace('/\.pdf$/i', '', trim((string) ($hermano->archivo_nombre ?? '')));
                $hRuta = (string) ($hermano->ruta_origen ?? '');
                $hPaginas = max(1, (int) ($hermano->paginas ?? $paginas));
                $hHash = trim((string) ($hermano->hash_pdf ?: $hashPdf));
                $hHashAnt = trim((string) ($hermano->hash_anterior ?: $hHash));
                $hHashNvo = trim((string) ($hermano->hash_nuevo ?: $hHash));
                $hDelId = $hermano->delegacion_id ?: $delegacionId;

                $refConservado = trim(
                    ($indicePdfId ? "ID #{$indicePdfId}" : '')
                    . ($archivoNuevoLimpio !== '' ? ($indicePdfId ? ' - ' : '') . $archivoNuevoLimpio : '')
                );
                $detalleCriterio = 'No considerado por criterio 02/12/2026'
                    . ($refConservado !== '' ? " (duplicado mismo hash; se conservó {$refConservado})." : ' (duplicado mismo hash).');

                $regHermano = [
                    'fecha_hora'                => now()->format('Y-m-d H:i:s'),
                    'turno'                     => $registro['turno'],
                    'user_id'                   => $usuario->id,
                    'categoria'                 => 'Captura',
                    'pc'                        => $registro['pc'],
                    'directorio'                => $directorio,
                    'lote'                      => $lote,
                    'accion'                    => 'no_considerado',
                    'archivo_original'          => $hNombreLimpio,
                    'archivo_nuevo'             => $hNombreLimpio,
                    'ruta'                      => $hRuta,
                    'ruta_origen'               => $hRuta,
                    'ruta_propuesta'            => null,
                    'ruta_destino'              => null,
                    'hash'                      => $hHash,
                    'archivo_danado'            => false,
                    'indice_pdf_id'             => $hIndiceId,
                    'revisar'                   => false,
                    'archivo_colision_id'       => null,
                    'ruta_colision'             => null,
                    'decision_revision'         => null,
                    'inconsistencia_codigo'     => null,
                    'inconsistencia_estado'     => null,
                    'inconsistencia_comentario' => null,
                    'estado_aplicacion'         => 'pendiente',
                    'detalles'                  => $detalleCriterio,
                    'paginas'                   => $hPaginas,
                    'tiempo_captura'            => 0,
                    'created_at'                => now(),
                    'updated_at'                => now(),
                ];

                if (in_array($tipoDocumento, ['registros', 'sellos'])) {
                    $regHermano['delegacion_id'] = $hDelId;
                }
                if ($tipoDocumento === 'sellos') {
                    $regHermano['tipo_sello']    = $tipoSello;
                    $regHermano['hash_anterior'] = $hHashAnt;
                    $regHermano['hash_nuevo']    = $hHashNvo;
                }

                $rowRotHermano = null;
                if ($tabla === 'auditoria_sellos') {
                    $rowRotHermano = DB::table('auditoria_sellos')
                        ->where('user_id', $usuario->id)
                        ->where('accion', 'rotar_pagina')
                        ->where(function ($q) use ($hIndiceId, $hNombreLimpio) {
                            if ($hIndiceId) {
                                $q->where('indice_pdf_id', $hIndiceId);
                            } else {
                                $q->where('archivo_original', $hNombreLimpio);
                            }
                        })
                        ->orderByDesc('id')
                        ->first();
                }

                if ($rowRotHermano) {
                    $regHermano['hash_anterior'] = $rowRotHermano->hash_anterior ?: $hHashAnt;
                    $regHermano['hash_nuevo']    = $rowRotHermano->hash_nuevo ?: $hHashNvo;
                    $regHermano['hash']          = $regHermano['hash_nuevo'] ?: $hHash;
                    unset($regHermano['created_at']);
                    DB::table($tabla)->where('id', $rowRotHermano->id)->update($regHermano);
                    $hAuditoriaId = (int) $rowRotHermano->id;
                } else {
                    $hAuditoriaId = DB::table($tabla)->insertGetId($regHermano);
                }

                if ($usarIndiceLocal) {
                    if ($hIndiceId) {
                        $indiceLocal->marcarTrabajado($hIndiceId, $usuario->id);
                        $obsActual = (string) (DB::table('indice_archivos_pdfs')->where('id', $hIndiceId)->value('observaciones') ?? '');
                        $obsNueva = trim($obsActual) === ''
                            ? 'No considerado por criterio 02/12/2026'
                            : (str_contains($obsActual, 'No considerado por criterio 02/12/2026')
                                ? $obsActual
                                : trim($obsActual) . ' | No considerado por criterio 02/12/2026');
                        DB::table('indice_archivos_pdfs')
                            ->where('id', $hIndiceId)
                            ->update(['observaciones' => $obsNueva]);
                    }
                    $hermano->delete();
                } else {
                    $hermano->update([
                        'estado'          => 'completado',
                        'completado_en'   => now(),
                        'tiempo_segundos' => 0,
                    ]);
                }

                $hermanosEliminadosCriterio[] = [
                    'auditoria_id'     => $hAuditoriaId,
                    'indice_pdf_id'    => $hIndiceId,
                    'archivo_original' => $hNombreLimpio,
                ];
            }
        }

        // Renovar la vigencia de las demás sesiones en_captura del usuario (incluyendo el 2.º PDF precargado)
        if ($usuario) {
            ArchivoSesion::where('user_id', $usuario->id)
                ->where('estado', 'en_captura')
                ->update(['expira_en' => now()->addMinutes(15)]);
        }

        // Si es inconsistencia, notificar en tiempo real a la campana del navbar del administrador
        if ($accion === 'inconsistencia') {
            try {
                broadcast(new InconsistenciaReportadaEvent([
                    'id'                    => $auditoriaId,
                    'tipo_documento'        => $tipoDocumento,
                    'capturista'            => $usuario?->name ?? 'Capturista',
                    'inconsistencia_codigo' => $codigoInconsistencia,
                    'archivo_original'      => $archivoOriginalLimpio,
                    'lote'                  => $lote,
                    'detalles'              => $detallesBase,
                ]));
            } catch (\Throwable $e) {
                // Continuar aunque Reverb no esté corriendo
            }
        }

        // Si el usuario está en periodo de gracia de fin de turno pero aún tiene hermanos del MISMO hash en_captura,
        // permitir terminar el PDF completo antes de bloquear por fin de horario
        $quedanHermanosMismoHash = (bool) ($usuario && $hashPdf && ArchivoSesion::where('user_id', $usuario->id)
            ->where('estado', 'en_captura')
            ->where(function ($q) use ($hashPdf) {
                $q->where('hash_pdf', $hashPdf)
                  ->orWhere('hash_anterior', $hashPdf)
                  ->orWhere('hash_nuevo', $hashPdf);
            })
            ->exists());
        $bloquearPorFinHorario = !$quedanHermanosMismoHash && (bool) ($evalHorario['ultimo_registro_gracia'] ?? false);

        return response()->json([
            'ok'                               => true,
            'solo_bd'                          => true,
            'auditoria_id'                     => $auditoriaId,
            'archivo_nuevo'                    => $archivoNuevoLimpio,
            'accion'                           => $accion,
            'es_sello_agregado'                => $esSelloAgregado,
            'revisar'                          => $revisar,
            'motivo_revision'                  => $revisar ? implode(' ', $motivosRevision) : null,
            'ruta_origen'                      => $rutaOrigen,
            'ruta_propuesta'                   => $rutaPropuesta,
            'ruta_nueva'                       => $rutaOrigen,
            'paginas'                          => $paginas,
            'hermanos_eliminados_criterio'     => $hermanosEliminadosCriterio,
            'lote_completado'                  => !$quedanHermanosMismoHash,
            'fuera_horario_despues_de_guardar' => $bloquearPorFinHorario,
            'aviso_horario'                    => $bloquearPorFinHorario ? ($evalHorario['mensaje'] ?? null) : null,
            'mensaje'                          => $revisar
                ? ('Registrado en BD y enviado a revisión: ' . implode(' ', $motivosRevision))
                : "Acción '{$accion}' registrada únicamente en BD (sin modificar archivo físico).",
        ]);
    }

    public function renombrar(Request $request)
    {
        return $this->registrarAccionSoloBd($request, 'auto');
    }

    public function agregarSello(Request $request)
    {
        return $this->registrarAccionSoloBd($request, 'agregar_sello');
    }

    public function validar(Request $request)
    {
        return $this->registrarAccionSoloBd($request, 'auto');
    }

    public function duplicar(Request $request)
    {
        return $this->registrarAccionSoloBd($request, 'duplicar');
    }

    public function inconsistencia(Request $request)
    {
        return $this->registrarAccionSoloBd($request, 'inconsistencia');
    }

    public function moverLibros(Request $request)
    {
        $archivosGrupo = $request->input('archivos_grupo');
        $items = [];
        $vistos = [];

        if (is_array($archivosGrupo) && count($archivosGrupo) > 0) {
            foreach ($archivosGrupo as $ag) {
                if (!is_array($ag)) {
                    continue;
                }
                $clave = ($ag['indice_pdf_id'] ?? '') . '|' . ($ag['sesion_id'] ?? '') . '|' . ($ag['archivo_original'] ?? '');
                if (isset($vistos[$clave])) {
                    continue;
                }
                $vistos[$clave] = true;
                $items[] = $ag;
            }
        }

        // Respaldo: si hay otras sesiones en_captura del mismo usuario con el mismo hash_pdf, incluirlas también
        $hashPdf = trim((string) ($request->input('hash_nuevo') ?: $request->input('hash') ?: $request->input('hash_anterior') ?: ''));
        $usuario = Auth::user();
        if ($hashPdf !== '' && $usuario) {
            $sesionesMismoHash = ArchivoSesion::where('user_id', $usuario->id)
                ->where('estado', 'en_captura')
                ->where('hash_pdf', $hashPdf)
                ->get();
            foreach ($sesionesMismoHash as $ses) {
                $clave = ($ses->indice_pdf_id ?? '') . '|' . $ses->id . '|' . ($ses->archivo_original ?? '');
                $yaEnLista = false;
                foreach ($items as $it) {
                    if ((!empty($it['indice_pdf_id']) && (int) $it['indice_pdf_id'] === (int) $ses->indice_pdf_id)
                        || (!empty($it['sesion_id']) && (int) $it['sesion_id'] === (int) $ses->id)) {
                        $yaEnLista = true;
                        break;
                    }
                }
                if (!$yaEnLista && !isset($vistos[$clave])) {
                    $vistos[$clave] = true;
                    $items[] = [
                        'sesion_id'        => $ses->id,
                        'indice_pdf_id'    => $ses->indice_pdf_id,
                        'ruta_origen'      => $ses->ruta_origen ?? '',
                        'archivo_original' => $ses->archivo_original ?? '',
                        'paginas'          => $ses->paginas ?: 1,
                        'hash'             => $ses->hash_pdf ?: $hashPdf,
                        'hash_anterior'    => $ses->hash_anterior ?: $hashPdf,
                        'hash_nuevo'       => $ses->hash_nuevo ?: $hashPdf,
                        'tipo_documento'   => $ses->tipo_documento ?: ($request->input('tipo_documento') ?: 'sellos'),
                        'delegacion_id'    => $ses->delegacion_id ?: $request->input('delegacion_id'),
                    ];
                }
            }
        }

        if (count($items) <= 1) {
            return $this->registrarAccionSoloBd($request, 'mover_libros');
        }

        $ultimaResp = null;
        $auditoriaIds = [];
        $fueraHorario = false;
        $avisoHorario = null;

        foreach ($items as $item) {
            $payload = array_merge($request->except('archivos_grupo'), [
                'sesion_id'        => $item['sesion_id'] ?? null,
                'indice_pdf_id'    => $item['indice_pdf_id'] ?? null,
                'ruta_origen'      => $item['ruta_origen'] ?? $request->input('ruta_origen', ''),
                'ruta_archivo'     => $item['ruta_origen'] ?? $request->input('ruta_archivo', ''),
                'archivo_original' => $item['archivo_original'] ?? '',
                'paginas'          => $item['paginas'] ?? $request->input('paginas', 1),
                'hash'             => $item['hash'] ?? $hashPdf,
                'hash_anterior'    => $item['hash_anterior'] ?? $hashPdf,
                'hash_nuevo'       => $item['hash_nuevo'] ?? $hashPdf,
                'tipo_documento'   => $item['tipo_documento'] ?? $request->input('tipo_documento', 'sellos'),
                'delegacion_id'    => $item['delegacion_id'] ?? $request->input('delegacion_id'),
                'mismo_hash'       => true,
            ]);

            $subRequest = Request::create($request->getRequestUri(), 'POST', $payload);
            $subRequest->setUserResolver($request->getUserResolver());
            $resp = $this->registrarAccionSoloBd($subRequest, 'mover_libros');
            $data = $resp->getData(true);
            $ultimaResp = $data;

            if (empty($data['ok'])) {
                return $resp;
            }
            if (!empty($data['auditoria_id'])) {
                $auditoriaIds[] = $data['auditoria_id'];
            }
            if (!empty($data['fuera_horario_despues_de_guardar'])) {
                $fueraHorario = true;
                $avisoHorario = $data['aviso_horario'] ?? $avisoHorario;
            }
        }

        $totalEnviados = count($auditoriaIds);
        return response()->json(array_merge($ultimaResp ?? [], [
            'ok'                               => true,
            'total_enviados_libros'            => $totalEnviados,
            'auditoria_ids'                    => $auditoriaIds,
            'fuera_horario_despues_de_guardar' => $fueraHorario,
            'aviso_horario'                    => $avisoHorario,
            'mensaje'                          => "Se marcaron {$totalEnviados} archivos con el mismo hash para mover a Libros.",
        ]));
    }

    public function eliminar(Request $request)
    {
        return $this->registrarAccionSoloBd($request, 'eliminar');
    }

    /**
     * Pospone ("skipea") el PDF actual previa autorización del supervisor y programa su liberación
     * exclusivamente para el mismo usuario al día siguiente al inicio de su turno.
     */
    public function posponerPdf(Request $request)
    {
        $usuario = Auth::user();
        if (!$usuario) {
            return response()->json(['ok' => false, 'mensaje' => 'Sesión no válida.'], 401);
        }

        $sesionIdReq = $request->input('sesion_id') ? (int) $request->input('sesion_id') : null;
        $sesion = null;
        if ($sesionIdReq) {
            $sesion = ArchivoSesion::where('id', $sesionIdReq)
                ->where('user_id', $usuario->id)
                ->first();
        }
        if (!$sesion) {
            $sesion = ArchivoSesion::where('user_id', $usuario->id)
                ->where('estado', 'en_captura')
                ->latest('id')
                ->first();
        }

        if (!$sesion) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'No se encontró una sesión activa del PDF para posponer.',
            ], 404);
        }

        $tz = config('app.timezone', 'America/Mexico_City');
        $turnoObj = $usuario->turnoRelacion;
        $nombreTurno = $turnoObj?->nombre ?? ($usuario->turno ?: 'Matutino');
        $horaInicio = $turnoObj?->hora_inicio ?: '08:00:00';
        if (strlen($horaInicio) === 5) {
            $horaInicio .= ':00';
        }

        $fechaManana = Carbon::now($tz)->addDay()->toDateString();
        $liberadoAPartirDe = Carbon::parse("{$fechaManana} {$horaInicio}", $tz);
        $motivo = trim((string) $request->input('motivo', 'Pospuesto con autorización para revisar en el siguiente turno'));

        // Posponer el PDF físico completo (si tiene varios registros con el mismo hash en sesión, posponer todos)
        $hashPdfActual = trim((string) $sesion->hash_pdf);
        $queryPosponer = ArchivoSesion::where('user_id', $usuario->id)
            ->where('estado', 'en_captura');
        if ($hashPdfActual !== '') {
            $queryPosponer->where('hash_pdf', $hashPdfActual);
        } else {
            $queryPosponer->where('id', $sesion->id);
        }

        $totalPospuestos = $queryPosponer->update([
            'estado'               => 'pospuesto',
            'user_id'              => $usuario->id,
            'liberado_a_partir_de' => $liberadoAPartirDe,
            'turno_pospuesto'      => $nombreTurno,
            'motivo_pospuesto'     => $motivo,
            'expira_en'            => null,
        ]);

        return response()->json([
            'ok'                   => true,
            'sesion_id'            => $sesion->id,
            'total_pospuestos'     => $totalPospuestos,
            'liberado_a_partir_de' => $liberadoAPartirDe->format('d/m/Y H:i'),
            'turno'                => $nombreTurno,
            'mensaje'              => "PDF pospuesto correctamente ({$totalPospuestos} registro(s)). Se liberará de nuevo para ti mañana ({$liberadoAPartirDe->format('d/m/Y H:i')}) en tu turno ({$nombreTurno}).",
        ]);
    }

    /**
     * Detecta el año del nombre del archivo (segunda parte separada por _).
     */
    private function detectarAnioDelNombre(string $nombre): ?string
    {
        $partes = explode('_', $nombre);
        if (count($partes) >= 2) {
            $anio = $partes[1];
            if (preg_match('/^\d{4}$/', $anio) && (int) $anio >= 2000 && (int) $anio <= 2100) {
                return $anio;
            }
        }
        return null;
    }

    // =========================================================
    // ROTAR PÁGINA
    // =========================================================

    /**
     * Rota una página específica de un PDF usando la librería FPDI/TCPDF.
     * (Requiere paquete setasign/fpdi instalado.)
     */
    /**
     * Rota físicamente una página específica de un PDF (y de todos los PDFs que compartan su mismo hash),
     * actualiza el caché local SSD, sincroniza con Stellum y registra hash_anterior y hash_nuevo en auditoria_sellos.
     */
    public function rotar(Request $request)
    {
        $usuario        = Auth::user();
        $disco          = (string) $request->input('disco', 'irec');
        $rutaArchivo    = trim((string) $request->input('ruta_archivo', ''));
        $rutaOrigenReq  = trim((string) $request->input('ruta_origen', ''));
        $pagina         = max(1, (int) $request->input('pagina', 1));
        $grados         = (int) $request->input('grados', 90);
        $delegacionId   = $request->input('delegacion_id');
        $lote           = trim((string) $request->input('lote', 'LOTE')) ?: 'LOTE';
        $sesionIdReq    = $request->input('sesion_id') ? (int) $request->input('sesion_id') : null;
        $indicePdfIdReq = $request->input('indice_pdf_id')
            ? (int) $request->input('indice_pdf_id')
            : (str_starts_with($rutaArchivo, 'stellum:') ? (int) substr($rutaArchivo, 8) : null);
        $hashReq         = trim((string) $request->input('hash', ''));
        $hashAnteriorReq = trim((string) $request->input('hash_anterior', ''));
        $rawGrupo        = $request->input('archivos_grupo');
        if (is_string($rawGrupo) && $rawGrupo !== '') {
            $decodedGrupo = json_decode($rawGrupo, true);
            $archivosGrupo = is_array($decodedGrupo) ? $decodedGrupo : [];
        } else {
            $archivosGrupo = is_array($rawGrupo) ? $rawGrupo : [];
        }

        // 1. Localizar la sesión activa del archivo y todas las sesiones del mismo grupo de hash
        $sesionBase = null;
        if ($sesionIdReq) {
            $sesionBase = ArchivoSesion::where('id', $sesionIdReq)
                ->when($usuario, fn ($q) => $q->where('user_id', $usuario->id))
                ->first();
        }
        if (!$sesionBase && $indicePdfIdReq && $usuario) {
            $sesionBase = ArchivoSesion::where('user_id', $usuario->id)
                ->where('indice_pdf_id', $indicePdfIdReq)
                ->latest('id')
                ->first();
        }
        if (!$sesionBase && $usuario) {
            $sesionBase = ArchivoSesion::where('user_id', $usuario->id)
                ->where('estado', 'en_captura')
                ->latest('id')
                ->first();
        }

        if (!$indicePdfIdReq && $sesionBase?->indice_pdf_id) {
            $indicePdfIdReq = (int) $sesionBase->indice_pdf_id;
        }
        if (!$delegacionId && $sesionBase?->delegacion_id) {
            $delegacionId = $sesionBase->delegacion_id;
        }

        $hashGrupoActual = $hashReq !== ''
            ? $hashReq
            : trim((string) ($sesionBase?->hash_pdf ?? ''));

        $sesionIdsReq = [];
        $indiceIdsGrupo = $indicePdfIdReq ? [$indicePdfIdReq] : [];
        foreach ($archivosGrupo as $itemG) {
            if (!empty($itemG['sesion_id'])) {
                $sesionIdsReq[] = (int) $itemG['sesion_id'];
            }
            if (!empty($itemG['indice_pdf_id'])) {
                $indiceIdsGrupo[] = (int) $itemG['indice_pdf_id'];
            }
        }
        $sesionIdsReq   = array_values(array_unique(array_filter($sesionIdsReq)));
        $indiceIdsGrupo = array_values(array_unique(array_filter($indiceIdsGrupo)));

        $sesionesGrupo = collect();
        if ($usuario) {
            $sesionesGrupo = ArchivoSesion::where('user_id', $usuario->id)
                ->whereIn('estado', ['en_captura', 'completado'])
                ->where(function ($q) use ($hashGrupoActual, $sesionIdsReq, $indiceIdsGrupo, $sesionBase) {
                    if ($hashGrupoActual !== '') {
                        $q->orWhere('hash_pdf', $hashGrupoActual)
                          ->orWhere('hash_nuevo', $hashGrupoActual)
                          ->orWhere('hash_anterior', $hashGrupoActual);
                    }
                    if (!empty($sesionIdsReq)) {
                        $q->orWhereIn('id', $sesionIdsReq);
                    }
                    if (!empty($indiceIdsGrupo)) {
                        $q->orWhereIn('indice_pdf_id', $indiceIdsGrupo);
                    }
                    if ($sesionBase) {
                        $q->orWhere('id', $sesionBase->id);
                    }
                })
                ->orderBy('id')
                ->get();
        }

        foreach ($sesionesGrupo as $sg) {
            if ($sg->indice_pdf_id) {
                $indiceIdsGrupo[] = (int) $sg->indice_pdf_id;
            }
        }
        $indiceIdsGrupo = array_values(array_unique(array_filter($indiceIdsGrupo)));

        // =========================================================================
        // FLUJO DE CAPTURA: SOLO REGISTRAR SOLICITUD DE ROTACIÓN PARA CALIDAD
        // No se modifica ningún archivo físico durante la captura; Calidad revisará
        // y ejecutará la rotación física (1 PDF -> reemplaza todo el grupo de mismo hash)
        // guardando hash_anterior y hash_nuevo.
        // =========================================================================
        $soloSolicitud = $request->boolean('solo_solicitud', true);
        if ($soloSolicitud) {
            $hashAnteriorSolicitud = $hashAnteriorReq !== ''
                ? $hashAnteriorReq
                : ($sesionBase?->hash_anterior ?: ($hashGrupoActual !== '' ? $hashGrupoActual : null));

            // Construir lista consolidada de todos los PDFs que comparten el mismo hash
            $mapaGrupo = [];
            foreach ($sesionesGrupo as $sg) {
                $key = $sg->indice_pdf_id ? ('id_' . $sg->indice_pdf_id) : ('nom_' . $sg->archivo_nombre);
                $mapaGrupo[$key] = [
                    'indice_pdf_id' => $sg->indice_pdf_id ? (int) $sg->indice_pdf_id : null,
                    'nombre'        => preg_replace('/\.pdf$/i', '', (string) $sg->archivo_nombre),
                    'ruta_origen'   => (string) ($sg->ruta_origen ?? ''),
                ];
            }
            foreach ($archivosGrupo as $ag) {
                if (!empty($ag['es_sello_agregado'])) {
                    continue;
                }
                $idAg  = !empty($ag['indice_pdf_id']) ? (int) $ag['indice_pdf_id'] : null;
                $nomAg = preg_replace('/\.pdf$/i', '', trim((string) ($ag['nombre'] ?? '')));
                if ($nomAg === '' && !$idAg) {
                    continue;
                }
                $key = $idAg ? ('id_' . $idAg) : ('nom_' . $nomAg);
                if (!isset($mapaGrupo[$key])) {
                    $mapaGrupo[$key] = [
                        'indice_pdf_id' => $idAg,
                        'nombre'        => $nomAg ?: $lote,
                        'ruta_origen'   => (string) ($ag['ruta_origen'] ?? ''),
                    ];
                }
            }
            $listaGrupoFinal = array_values($mapaGrupo);
            $archivoPrincipal = !empty($listaGrupoFinal[0]['nombre'])
                ? $listaGrupoFinal[0]['nombre']
                : preg_replace('/\.pdf$/i', '', (string) ($sesionBase?->archivo_nombre ?: $lote));
            $rutaPrincipal = !empty($listaGrupoFinal[0]['ruta_origen'])
                ? $listaGrupoFinal[0]['ruta_origen']
                : ($rutaOrigenReq ?: (string) ($sesionBase?->ruta_origen ?? ''));
            $totalPaginasReq = max($pagina, (int) ($request->input('total_paginas') ?: ($sesionBase?->paginas ?: 1)));
            $totalPdfsGrupo  = max(1, count($listaGrupoFinal));

            // Si ya existe una solicitud pendiente para la misma página de este mismo hash/PDF, actualizar el ángulo sugerido
            $existenteSol = SolicitudRotacion::where('estado', 'pendiente')
                ->where('pagina', $pagina)
                ->where(function ($q) use ($hashAnteriorSolicitud, $indicePdfIdReq, $archivoPrincipal) {
                    if ($hashAnteriorSolicitud) {
                        $q->where('hash_anterior', $hashAnteriorSolicitud);
                    } elseif ($indicePdfIdReq) {
                        $q->where('indice_pdf_id', $indicePdfIdReq);
                    } else {
                        $q->where('archivo_original', $archivoPrincipal);
                    }
                })
                ->first();

            if ($existenteSol) {
                $existenteSol->update([
                    'grados'           => $grados,
                    'total_paginas'    => max((int) $existenteSol->total_paginas, $totalPaginasReq),
                    'total_pdfs_grupo' => max((int) $existenteSol->total_pdfs_grupo, $totalPdfsGrupo),
                    'archivos_grupo'   => !empty($listaGrupoFinal) ? $listaGrupoFinal : $existenteSol->archivos_grupo,
                    'solicitado_por'   => $usuario?->id ?: $existenteSol->solicitado_por,
                ]);
                $sol = $existenteSol;
            } else {
                $sol = SolicitudRotacion::create([
                    'indice_pdf_id'    => $indicePdfIdReq,
                    'delegacion_id'    => $delegacionId ?: $sesionBase?->delegacion_id,
                    'archivo_original' => $archivoPrincipal,
                    'ruta_origen'      => $rutaPrincipal,
                    'hash_anterior'    => $hashAnteriorSolicitud,
                    'pagina'           => $pagina,
                    'grados'           => $grados,
                    'total_paginas'    => $totalPaginasReq,
                    'total_pdfs_grupo' => $totalPdfsGrupo,
                    'archivos_grupo'   => !empty($listaGrupoFinal) ? $listaGrupoFinal : null,
                    'estado'           => 'pendiente',
                    'solicitado_por'   => $usuario?->id,
                ]);
            }

            // Renovar vigencia de sesiones activas del capturista
            if ($usuario) {
                ArchivoSesion::where('user_id', $usuario->id)
                    ->where('estado', 'en_captura')
                    ->update(['expira_en' => now()->addMinutes(15)]);
            }

            $dirTxt = $grados === -90 ? '-90° (izquierda)' : ($grados === 180 ? '180° (invertir)' : '+90° (derecha)');
            return response()->json([
                'ok'             => true,
                'solo_solicitud' => true,
                'solicitud_id'   => $sol->id,
                'pagina'         => $pagina,
                'grados'         => $grados,
                'total_grupo'    => $totalPdfsGrupo,
                'mensaje'        => "Página {$pagina} marcada ({$dirTxt}) para rotación física por Calidad"
                    . ($totalPdfsGrupo > 1 ? " ({$totalPdfsGrupo} PDFs con el mismo hash)." : '.'),
            ]);
        }

        // 2. Resolver archivo físico fuente para leer y rotar:
        //    a) Archivo enviado directamente desde VPN Directo del navegador (pdf_file)
        //    b) Ya existente en caché SSD local (instantáneo)
        //    c) Ruta directa VPN/red local en el servidor (UNC o VPN_PDF_ROOT)
        //    d) Como último respaldo, descargar desde Stellum al caché SSD
        $cache = app(PdfCacheService::class);
        $rutaFuenteFisica = null;
        $idParaCache = $indicePdfIdReq ?: ($indiceIdsGrupo[0] ?? null);

        if ($request->hasFile('pdf_file') && $request->file('pdf_file')->isValid()) {
            $uploadedPath = $request->file('pdf_file')->getRealPath();
            if ($uploadedPath && is_file($uploadedPath) && @filesize($uploadedPath) > 100) {
                $rutaFuenteFisica = $uploadedPath;
            }
        }

        if (!$rutaFuenteFisica && $idParaCache && $cache->existeEnCache((int) $idParaCache)) {
            $rutaFuenteFisica = $cache->rutaArchivo((int) $idParaCache);
        }

        if (!$rutaFuenteFisica) {
            // Intentar con ruta_origen directa (Windows UNC o montaje Linux VPN_PDF_ROOT) si existe en este servidor
            $posiblesRutas = array_filter([
                $rutaOrigenReq,
                $sesionBase?->ruta_origen,
                !str_starts_with($rutaArchivo, 'stellum:') ? $rutaArchivo : null,
            ]);
            $vpnRoot = rtrim((string) env('VPN_PDF_ROOT', ''), '/\\');
            foreach ($posiblesRutas as $pr) {
                if ($pr && @is_file($pr) && @is_readable($pr)) {
                    $rutaFuenteFisica = $pr;
                    break;
                }
                if ($pr && $vpnRoot !== '') {
                    $rel = preg_replace('#^\\\\\\\\[^\\\\]+\\\\[^\\\\]+\\\\?#', '', (string) $pr);
                    $candMount = $vpnRoot . DIRECTORY_SEPARATOR . str_replace(['\\', '/'], DIRECTORY_SEPARATOR, ltrim((string) $rel, '\\/'));
                    if (@is_file($candMount) && @is_readable($candMount)) {
                        $rutaFuenteFisica = $candMount;
                        break;
                    }
                }
            }
        }

        if (!$rutaFuenteFisica && $idParaCache) {
            $timeout = max(30, (int) config('services.stellum_bridge.pdf_download_timeout', 240));
            @set_time_limit($timeout + 30);
            $resCache = $cache->asegurarEnCache((int) $idParaCache, $timeout);
            if (!empty($resCache['ok']) && !empty($resCache['path']) && is_file($resCache['path'])) {
                $rutaFuenteFisica = $resCache['path'];
            }
        }

        if (!$rutaFuenteFisica) {
            // Fallback a disco configurado legado (irec, cats, rciv)
            $rutaConfigurada = $this->obtenerRutaRaizConfigurada($disco);
            if (in_array($disco, ['irec', 'cats', 'rciv']) || $rutaConfigurada) {
                $storage = in_array($disco, ['irec', 'cats', 'rciv'])
                    ? Storage::disk($disco)
                    : Storage::build(['driver' => 'local', 'root' => $rutaConfigurada]);
                $rutaNormalizada = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rutaArchivo);
                $candidataStorage = $storage->path($rutaNormalizada);
                if (is_file($candidataStorage)) {
                    $rutaFuenteFisica = $candidataStorage;
                }
            }
        }

        if (!$rutaFuenteFisica || !is_file($rutaFuenteFisica)) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'No se pudo acceder al archivo físico del PDF para rotarlo.',
            ]);
        }

        $tempOri = null;
        $tempDest = null;

        try {
            $hashArchivoActual = (string) @hash_file('sha256', $rutaFuenteFisica);

            // Conservar el hash_anterior original si ya se había rotado antes en la misma sesión
            $hashAnteriorOriginal = $hashAnteriorReq !== ''
                ? $hashAnteriorReq
                : ($sesionBase?->hash_anterior ?: ($hashGrupoActual !== '' ? $hashGrupoActual : $hashArchivoActual));

            $tempOri  = tempnam(sys_get_temp_dir(), 'pdf_ori_');
            $tempDest = tempnam(sys_get_temp_dir(), 'pdf_dest_');
            @copy($rutaFuenteFisica, $tempOri);

            $pdf = new RotatableFpdi();
            $cantPaginas = (int) $pdf->setSourceFile($tempOri);

            if ($pagina > $cantPaginas) {
                return response()->json([
                    'ok'      => false,
                    'mensaje' => "La página {$pagina} excede el total de páginas del PDF ({$cantPaginas}).",
                ]);
            }

            $anguloRotacion = (($grados % 360) + 360) % 360;
            // En el sistema de coordenadas de FPDF/PDF (origen abajo-izquierda, eje Y hacia arriba),
            // la matriz [cos(a) sin(a) -sin(a) cos(a)] rota en sentido ANTIHORARIO (izquierda).
            // Para que +90° rote a la DERECHA (sentido horario) y -90° (270°) rote a la IZQUIERDA (antihorario),
            // convertimos el ángulo horario de la interfaz al ángulo antihorario de FPDF:
            $anguloFpdf = (360 - $anguloRotacion) % 360;

            for ($i = 1; $i <= $cantPaginas; $i++) {
                $tpl  = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);

                $wOrig = $size['width'];
                $hOrig = $size['height'];

                if ($i === $pagina) {
                    if ($anguloRotacion === 90 || $anguloRotacion === 270) {
                        $wNueva = $hOrig;
                        $hNueva = $wOrig;
                        $pdf->AddPage($wNueva > $hNueva ? 'L' : 'P', [$wNueva, $hNueva]);
                        $pdf->Rotate($anguloFpdf, $wNueva / 2, $hNueva / 2);
                        $pdf->useTemplate($tpl, ($wNueva - $wOrig) / 2, ($hNueva - $hOrig) / 2, $wOrig, $hOrig);
                        $pdf->Rotate(0);
                    } elseif ($anguloRotacion === 180) {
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

            // 3. Propagar el PDF rotado físicamente a TODOS los archivos que comparten el mismo hash:
            //    a) En Stellum (vía StellumBridgeService -> actualiza archivos físicos en Stellum e indice_archivos_pdfs.hash)
            $archivosRotadosStellum = 0;
            $bridge = app(StellumBridgeService::class);
            $respStellum = $bridge->rotarPdfPorHash([
                'hash_anterior'  => $hashGrupoActual ?: $hashAnteriorOriginal,
                'indice_pdf_ids' => $indiceIdsGrupo,
                'pagina'         => $pagina,
                'grados'         => $grados,
                'pdf_base64'     => base64_encode($binarioRotado),
            ]);

            if (!empty($respStellum['ok'])) {
                $archivosRotadosStellum = (int) ($respStellum['archivos_rotados'] ?? $respStellum['registros_bd'] ?? 0);
                if (!empty($respStellum['ids']) && is_array($respStellum['ids'])) {
                    $indiceIdsGrupo = array_values(array_unique(array_merge(
                        $indiceIdsGrupo,
                        array_map('intval', $respStellum['ids'])
                    )));
                }
            }

            //    b) En el caché local SSD de Captura-IREC para TODOS los indice_pdf_id del grupo con el mismo hash
            foreach ($indiceIdsGrupo as $idCache) {
                if ($idCache > 0) {
                    $cache->reemplazarDesdeArchivo((int) $idCache, $tempDest, $hashNuevo);
                }
            }

            //    b.2) Actualizar el hash en la tabla local indice_archivos_pdfs si existe
            if (!empty($indiceIdsGrupo) && $hashNuevo !== '') {
                app(IndicePdfLocalService::class)->actualizarHash($indiceIdsGrupo, $hashNuevo);
            }

            //    c) En cualquier ruta física local accesible (si Captura-IREC y los PDFs comparten disco local)
            $rutasLocalesEscritas = [];
            $candidatasLocales = [$rutaFuenteFisica, $rutaOrigenReq, $sesionBase?->ruta_origen];
            foreach ($sesionesGrupo as $sg) {
                if (!empty($sg->ruta_origen)) {
                    $candidatasLocales[] = $sg->ruta_origen;
                }
            }
            foreach ($archivosGrupo as $ag) {
                if (!empty($ag['ruta_origen'])) {
                    $candidatasLocales[] = $ag['ruta_origen'];
                }
            }
            foreach (array_unique(array_filter($candidatasLocales)) as $rLoc) {
                if (!str_starts_with((string) $rLoc, 'stellum:') && is_file($rLoc) && is_writable($rLoc) && !isset($rutasLocalesEscritas[$rLoc])) {
                    @copy($tempDest, $rLoc);
                    $rutasLocalesEscritas[$rLoc] = true;
                }
            }

            // 4. Actualizar hash_anterior, hash_nuevo y hash_pdf en todas las sesiones activas del grupo
            foreach ($sesionesGrupo as $sg) {
                $sg->update([
                    'hash_anterior' => $sg->hash_anterior ?: $hashAnteriorOriginal,
                    'hash_nuevo'    => $hashNuevo,
                    'hash_pdf'      => $hashNuevo,
                    'paginas'       => $cantPaginas,
                    'expira_en'     => now()->addMinutes(15),
                ]);
            }

            // 5. Registrar/actualizar hash_anterior y hash_nuevo en auditoria_sellos para TODOS los PDFs del grupo en sesión
            $dirTexto = ($anguloRotacion === 270)
                ? '-90° (izquierda)'
                : ($anguloRotacion === 180 ? '180° (invertido)' : '+90° (derecha)');

            $itemsParaAuditoria = [];
            if ($sesionesGrupo->isNotEmpty()) {
                foreach ($sesionesGrupo as $sg) {
                    $key = $sg->indice_pdf_id ? ('id_' . $sg->indice_pdf_id) : ('nom_' . $sg->archivo_nombre);
                    $itemsParaAuditoria[$key] = [
                        'indice_pdf_id' => $sg->indice_pdf_id,
                        'nombre'        => preg_replace('/\.pdf$/i', '', (string) $sg->archivo_nombre),
                        'ruta_origen'   => $sg->ruta_origen ?: $rutaFuenteFisica,
                        'delegacion_id' => $sg->delegacion_id ?: $delegacionId,
                    ];
                }
            }
            foreach ($archivosGrupo as $ag) {
                if (!empty($ag['es_sello_agregado'])) {
                    continue;
                }
                $idAg  = !empty($ag['indice_pdf_id']) ? (int) $ag['indice_pdf_id'] : null;
                $nomAg = preg_replace('/\.pdf$/i', '', trim((string) ($ag['nombre'] ?? '')));
                if ($nomAg === '' && !$idAg) {
                    continue;
                }
                $key = $idAg ? ('id_' . $idAg) : ('nom_' . $nomAg);
                if (!isset($itemsParaAuditoria[$key])) {
                    $itemsParaAuditoria[$key] = [
                        'indice_pdf_id' => $idAg,
                        'nombre'        => $nomAg ?: pathinfo($rutaFuenteFisica, PATHINFO_FILENAME),
                        'ruta_origen'   => $ag['ruta_origen'] ?? $rutaFuenteFisica,
                        'delegacion_id' => $delegacionId,
                    ];
                }
            }
            if (empty($itemsParaAuditoria)) {
                $nomDefault = preg_replace('/\.pdf$/i', '', (string) ($sesionBase?->archivo_nombre ?: pathinfo($rutaFuenteFisica, PATHINFO_FILENAME)));
                $itemsParaAuditoria['default'] = [
                    'indice_pdf_id' => $indicePdfIdReq,
                    'nombre'        => $nomDefault,
                    'ruta_origen'   => $sesionBase?->ruta_origen ?: $rutaFuenteFisica,
                    'delegacion_id' => $delegacionId,
                ];
            }

            $totalGrupo = count($itemsParaAuditoria);
            $detalleRotacion = "Página {$pagina} de {$cantPaginas} rotada {$dirTexto} físicamente"
                . ($totalGrupo > 1 ? " (aplicado a {$totalGrupo} PDFs con el mismo hash)." : ".");

            $turnoNombre = $usuario?->turnoRelacion?->nombre ?? $usuario?->turno ?? 'Matutino';
            $pcActual    = $this->obtenerPcActual($request, $usuario);

            foreach ($itemsParaAuditoria as $itemAud) {
                $idPdfItem  = $itemAud['indice_pdf_id'] ? (int) $itemAud['indice_pdf_id'] : null;
                $nombreItem = (string) $itemAud['nombre'];
                $rutaItem   = (string) $itemAud['ruta_origen'];
                $delIdItem  = $itemAud['delegacion_id'] ?: $delegacionId;

                $carpetaPadreItem = $rutaItem !== '' ? basename(dirname(str_replace('\\', '/', $rutaItem))) : '';
                $loteItem = ($carpetaPadreItem !== '' && $carpetaPadreItem !== '.' && $carpetaPadreItem !== '/')
                    ? $carpetaPadreItem
                    : $lote;

                // Verificar si este PDF del grupo ya tiene un registro en auditoria_sellos en esta sesión
                $existente = DB::table('auditoria_sellos')
                    ->when($usuario, fn ($q) => $q->where('user_id', $usuario->id))
                    ->where(function ($q) use ($idPdfItem, $nombreItem) {
                        if ($idPdfItem) {
                            $q->where('indice_pdf_id', $idPdfItem);
                        } else {
                            $q->where('archivo_original', $nombreItem);
                        }
                    })
                    ->orderByDesc('id')
                    ->first();

                if ($existente) {
                    $hashAntCons = $existente->hash_anterior ?: $hashAnteriorOriginal;
                    $detPrevio   = trim((string) $existente->detalles);
                    $nuevoDet    = $existente->accion === 'rotar_pagina'
                        ? $detalleRotacion
                        : trim($detPrevio . ' | ' . $detalleRotacion);

                    DB::table('auditoria_sellos')
                        ->where('id', $existente->id)
                        ->update([
                            'hash'          => $hashNuevo,
                            'hash_anterior' => $hashAntCons,
                            'hash_nuevo'    => $hashNuevo,
                            'paginas'       => $cantPaginas,
                            'detalles'      => $nuevoDet,
                            'updated_at'    => now(),
                        ]);
                } else {
                    DB::table('auditoria_sellos')->insert([
                        'fecha_hora'        => now()->format('Y-m-d H:i:s'),
                        'turno'             => $turnoNombre,
                        'user_id'           => $usuario?->id,
                        'categoria'         => 'Rotación',
                        'pc'                => $pcActual,
                        'directorio'        => $disco,
                        'lote'              => $loteItem,
                        'accion'            => 'rotar_pagina',
                        'archivo_original'  => $nombreItem,
                        'archivo_nuevo'     => $nombreItem,
                        'ruta'              => $rutaItem,
                        'ruta_origen'       => $rutaItem,
                        'ruta_propuesta'    => $rutaItem,
                        'ruta_destino'      => null,
                        'indice_pdf_id'     => $idPdfItem,
                        'hash'              => $hashNuevo,
                        'hash_anterior'     => $hashAnteriorOriginal,
                        'hash_nuevo'        => $hashNuevo,
                        'delegacion_id'     => $delIdItem,
                        'paginas'           => $cantPaginas,
                        'detalles'          => $detalleRotacion,
                        'estado_aplicacion' => 'aplicado',
                        'created_at'        => now(),
                        'updated_at'        => now(),
                    ]);
                }
            }

            return response()->json([
                'ok'                       => true,
                'pagina'                   => $pagina,
                'grados'                   => $grados,
                'direccion'                => $dirTexto,
                'total_paginas'            => $cantPaginas,
                'hash_anterior'            => $hashAnteriorOriginal,
                'hash_nuevo'               => $hashNuevo,
                'total_grupo'              => $totalGrupo,
                'archivos_rotados_stellum' => $archivosRotadosStellum,
                'ids_actualizados'         => $indiceIdsGrupo,
                'mensaje'                  => $totalGrupo > 1
                    ? "Página {$pagina} rotada {$dirTexto} físicamente para los {$totalGrupo} PDFs con el mismo hash."
                    : "Página {$pagina} rotada {$dirTexto} físicamente y registrada en auditoría.",
            ]);
        } catch (\Throwable $e) {
            \Log::error("Error al rotar PDF: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'ok'      => false,
                'mensaje' => 'Error al rotar el PDF: ' . $e->getMessage(),
            ]);
        } finally {
            if ($tempOri && is_file($tempOri)) {
                @unlink($tempOri);
            }
            if ($tempDest && is_file($tempDest)) {
                @unlink($tempDest);
            }
        }
    }

    // =========================================================
    // LIBERAR LOTE
    // =========================================================

    /**
     * Libera la sesión de archivo individual activa del usuario.
     */
    public function liberarLote(Request $request)
    {
        $userId = Auth::id();
        if (!$userId) {
            return response()->json(['ok' => false, 'mensaje' => 'No autenticado.'], 401);
        }

        $sesionId = $request->input('lote_id');
        $query = ArchivoSesion::where('user_id', $userId)->where('estado', 'en_captura');
        if ($sesionId) {
            $query->where('id', $sesionId);
        }

        $idsIndice = (clone $query)->pluck('indice_pdf_id')->filter()->map(fn ($v) => (int) $v)->all();
        $borrados = $query->delete();

        $liberadosLocal = 0;
        $indiceLocal = app(IndicePdfLocalService::class);
        if ($indiceLocal->estaActivo()) {
            if ($sesionId) {
                $liberadosLocal = $indiceLocal->liberar($idsIndice);
            } else {
                $liberadosLocal = $indiceLocal->liberarUsuario((int) $userId);
                if (!empty($idsIndice)) {
                    $liberadosLocal += $indiceLocal->liberar($idsIndice);
                }
            }
        }

        if ($borrados > 0 || $liberadosLocal > 0) {
            return response()->json([
                'ok'              => true,
                'sesiones'        => $borrados,
                'indice_liberado' => $liberadosLocal,
            ]);
        }

        return response()->json(['ok' => false, 'mensaje' => 'No hay sesión de archivo activa para liberar.']);
    }

    /**
     * Renueva la vigencia (expira_en = +15 min) de las sesiones en_captura del usuario autenticado.
     * Llamado cada 3 minutos desde la estación de captura mientras la pestaña siga activa.
     */
    public function heartbeat(Request $request)
    {
        $userId = Auth::id();
        if (!$userId) {
            return response()->json(['ok' => false, 'mensaje' => 'No autenticado.'], 401);
        }

        $nuevaExp = now()->addMinutes(15);
        $idsIndice = ArchivoSesion::where('user_id', $userId)
            ->where('estado', 'en_captura')
            ->pluck('indice_pdf_id')
            ->filter()
            ->map(fn ($v) => (int) $v)
            ->all();

        $actualizadas = ArchivoSesion::where('user_id', $userId)
            ->where('estado', 'en_captura')
            ->update(['expira_en' => $nuevaExp]);

        if (!empty($idsIndice) && Schema::hasTable('indice_archivos_pdfs')) {
            DB::table('indice_archivos_pdfs')
                ->whereIn('id', $idsIndice)
                ->where('asignado_a', $userId)
                ->where('trabajado', 0)
                ->update(['asignado_en' => now()]);
        }

        return response()->json([
            'ok'           => true,
            'actualizadas' => $actualizadas,
            'expira_en'    => $nuevaExp->toIso8601String(),
        ]);
    }

    /**
     * Obtiene el catálogo activo de inconsistencias ordenado por frecuencia de uso (más usadas primero).
     */
    private function obtenerCatalogoInconsistenciasOrdenado()
    {
        $items = CatalogoInconsistencia::where('activo', true)
            ->orderBy('codigo')
            ->get(['id', 'codigo', 'tipo', 'motivo_rechazo', 'accion_correctiva']);

        if ($items->isEmpty()) {
            return $items;
        }

        $conteos = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('inconsistencias_sellos')
                && DB::table('inconsistencias_sellos')->exists()
            ) {
                $rows = DB::table('inconsistencias_sellos')
                    ->selectRaw('UPPER(TRIM(codigo)) as cod, COUNT(*) as total')
                    ->whereNotNull('codigo')
                    ->where('codigo', '!=', '')
                    ->groupBy(DB::raw('UPPER(TRIM(codigo))'))
                    ->get();
                foreach ($rows as $r) {
                    $conteos[(string) $r->cod] = (int) $r->total;
                }
            } else {
                $rows = DB::table('auditoria_sellos')
                    ->selectRaw('UPPER(TRIM(inconsistencia_codigo)) as cod, COUNT(*) as total')
                    ->whereNotNull('inconsistencia_codigo')
                    ->where('inconsistencia_codigo', '!=', '')
                    ->groupBy(DB::raw('UPPER(TRIM(inconsistencia_codigo))'))
                    ->get();
                foreach ($rows as $r) {
                    $conteos[(string) $r->cod] = (int) $r->total;
                }
            }
        } catch (\Throwable $e) {
            $conteos = [];
        }

        return $items->map(function ($it) use ($conteos) {
            $cod = strtoupper(trim((string) $it->codigo));
            $it->setAttribute('usos', (int) ($conteos[$cod] ?? 0));
            return $it;
        })->sortBy([
            ['usos', 'desc'],
            ['codigo', 'asc'],
        ])->values();
    }

    /**
     * Devuelve el catálogo activo de inconsistencias para recargarlo en caliente desde la estación de captura.
     */
    public function catalogoInconsistencias()
    {
        $items = $this->obtenerCatalogoInconsistenciasOrdenado();

        return response()->json([
            'ok'    => true,
            'items' => $items,
        ]);
    }

    // =========================================================
    // AUDITORÍA (desde la web)
    // =========================================================

    /**
     * Registra una auditoría de captura desde el frontend web.
     */
    public function auditoria(Request $request)
    {
        $usuario = Auth::user();

        $delegacionId = $request->input('delegacion_id');
        if ($delegacionId) {
            $delegacion = Delegaciones::find($delegacionId);
            if (!$delegacion) {
                $delegacionId = null;
            }
        }

        $rutaOrigen = $request->input('ruta_origen', $request->input('ruta'));
        $rutaDestino = $request->input('ruta_destino', $request->input('ruta'));
        $inspeccion = PdfService::inspeccionarPdf($rutaDestino ?: $rutaOrigen);

        DB::table('auditoria_registros')->insert([
            'fecha_hora' => now(),
            'turno' => $request->input('turno', $usuario ? $usuario->turno : null),
            'user_id' => $usuario ? $usuario->id : null,
            'categoria' => 'Captura',
            'pc' => $request->input('pc', 'Web'),
            'directorio' => $request->input('disco'),
            'delegacion_id' => $delegacionId,
            'lote' => $request->input('nombre_lote'),
            'accion' => $request->input('accion'),
            'archivo_original' => $request->input('archivo_original'),
            'archivo_nuevo' => $request->input('archivo_nuevo'),
            'ruta' => $request->input('ruta'),
            'ruta_origen' => $rutaOrigen,
            'ruta_destino' => $rutaDestino,
            'hash' => $request->input('hash', $inspeccion['hash']),
            'archivo_danado' => (bool) $request->input('archivo_danado', $inspeccion['archivo_danado']),
            'detalles' => $request->input('detalles'),
            'paginas' => (int) $request->input('paginas', $inspeccion['paginas'] ?: 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            broadcast(new LoteActualizadoEvent('auditoria_registrada', [
                'user_id' => $usuario?->id,
                'lote'    => $request->input('nombre_lote'),
                'accion'  => $request->input('accion'),
            ]));
        } catch (\Throwable $e) {
            // Continuar si el servidor WebSocket no está activo
        }

        return response()->json(['ok' => true]);
    }

    // =========================================================
    // API LEGADA (registrar desde VB.NET)
    // =========================================================

    /**
     * Registra auditorías de captura provenientes de la aplicación VB.NET.
     */
    public function registrar(Request $request)
    {
        $datos = $request->all();
        // \Log::info("Auditoría recibida desde la aplicación de escritorio:", ['datos' => $datos]);

        $registrosAGuardar = [];

        if (isset($datos['Registros']) && is_array($datos['Registros'])) {
            $registrosAGuardar = $datos['Registros'];
        } elseif (isset($datos[0]) && is_array($datos[0])) {
            $registrosAGuardar = $datos;
        } else {
            $registrosAGuardar[] = $datos;
        }

        $insertados = 0;
        $fechaActual = now();
        $errores = [];

        foreach ($registrosAGuardar as $index => $originalReg) {
            if (empty($originalReg) || !is_array($originalReg)) {
                continue;
            }

            try {
                $reg = array_change_key_case($originalReg, CASE_LOWER);
                $fechaHora = $reg['fechahora'] ?? $reg['fecha_hora'] ?? null;

                if (!$fechaHora) {
                    $errores[] = "Registro {$index}: Falta el campo de fecha y hora.";
                    \Log::warning("Registro de auditoría sin fecha_hora:", ['registro' => $originalReg]);
                    continue;
                }

                // Prevenir que registros con fecha del futuro (relojes desajustados) entren a la BD
                $timestampRecibido = strtotime($fechaHora);
                if ($timestampRecibido !== false && $timestampRecibido > time() + 300) {
                    $fechaHora = now()->toDateTimeString();
                }

                $paginasVal = 0;
                if (isset($reg['paginas'])) {
                    $paginasVal = (int) $reg['paginas'];
                } elseif (isset($reg['pagina'])) {
                    $paginasVal = (int) $reg['pagina'];
                }

                // Resolver user_id
                $userIdDirecto = $reg['userid'] ?? $reg['user_id'] ?? null;
                $userVal = $reg['usuario'] ?? null;
                $nombreVal = $reg['nombrecompleto'] ?? $reg['nombre_completo'] ?? null;
                $userId = null;

                if ($userIdDirecto && (int) $userIdDirecto > 0) {
                    $userId = (int) $userIdDirecto;
                } elseif ($userVal || $nombreVal) {
                    $userQuery = User::query();
                    if ($userVal) {
                        $userQuery->where('user', $userVal);
                    }
                    if ($nombreVal) {
                        $userQuery->orWhere('name', $nombreVal);
                    }
                    $userObj = $userQuery->first();
                    if ($userObj) {
                        $userId = $userObj->id;
                    }
                }

                // Resolver delegacion_id
                $delIdDirecto = $reg['delegacionidnumerico'] ?? $reg['delegacion_id_numerico'] ?? null;
                $delIdInput = $reg['delegacionid'] ?? $reg['delegacion_id'] ?? null;
                $delNombreInput = $reg['delegacionnombre'] ?? $reg['delegacion_nombre'] ?? null;
                $delegacionId = null;

                if ($delIdDirecto && (int) $delIdDirecto > 0) {
                    $delegacionId = (int) $delIdDirecto;
                } elseif ($delIdInput || $delNombreInput) {
                    $delQuery = Delegaciones::query();
                    if ($delIdInput) {
                        if (is_numeric($delIdInput)) {
                            $delQuery->where('id', $delIdInput)->orWhere('clave', $delIdInput);
                        } else {
                            $delQuery->where('clave', $delIdInput);
                        }
                    }
                    if ($delNombreInput) {
                        $delQuery->orWhere('nombre', $delNombreInput);
                    }
                    $delObj = $delQuery->first();
                    if ($delObj) {
                        $delegacionId = $delObj->id;
                    }
                }

                if ($userId && $userId > 0) {
                    $this->asegurarUsuarioExiste($userId, [
                        'user' => $userVal,
                        'name' => $nombreVal
                    ]);
                }

                if ($delegacionId && $delegacionId > 0) {
                    $this->asegurarDelegacionExiste($delegacionId, [
                        'nombre' => $delNombreInput,
                        'clave' => $delIdInput
                    ]);
                }

                // Prevenir duplicados: verificar si ya existe un registro idéntico
                $accionVal = $reg['accion'] ?? null;
                $archivoOriginalVal = $reg['archivooriginal'] ?? $reg['archivo_original'] ?? null;

                $duplicado = DB::table('auditoria_registros')
                    ->where('fecha_hora', $fechaHora)
                    ->where('accion', $accionVal)
                    ->where('archivo_original', $archivoOriginalVal)
                    ->where(function ($q) use ($userId, $reg) {
                        if ($userId) {
                            $q->where('user_id', $userId);
                        } else {
                            $q->where('pc', $reg['pc'] ?? null);
                        }
                    })
                    ->exists();

                if ($duplicado) {
                    continue; // Ya existe, saltar sin error
                }

                $rutaVal = $reg['ruta'] ?? null;
                $rutaOrigenVal = $reg['ruta_origen'] ?? $reg['rutaorigen'] ?? $rutaVal;
                $rutaDestinoVal = $reg['ruta_destino'] ?? $reg['rutadestino'] ?? $rutaVal;
                $inspeccion = PdfService::inspeccionarPdf($rutaDestinoVal ?: $rutaOrigenVal);

                DB::table('auditoria_registros')->insert([
                    'fecha_hora' => $fechaHora,
                    'turno' => $reg['turno'] ?? null,
                    'user_id' => $userId,
                    'categoria' => $reg['categoria'] ?? null,
                    'pc' => $reg['pc'] ?? null,
                    'directorio' => $reg['directorio'] ?? null,
                    'delegacion_id' => $delegacionId,
                    'lote' => $reg['lote'] ?? null,
                    'accion' => $accionVal,
                    'archivo_original' => $archivoOriginalVal,
                    'archivo_nuevo' => $reg['archivonuevo'] ?? $reg['archivo_nuevo'] ?? null,
                    'ruta' => $rutaVal,
                    'ruta_origen' => $rutaOrigenVal,
                    'ruta_destino' => $rutaDestinoVal,
                    'hash' => $reg['hash'] ?? $inspeccion['hash'],
                    'archivo_danado' => (bool) ($reg['archivo_danado'] ?? $inspeccion['archivo_danado']),
                    'detalles' => $reg['detalles'] ?? null,
                    'paginas' => $paginasVal ?: $inspeccion['paginas'],
                    'tiempo_captura' => $reg['tiempo_captura'] ?? $reg['tiempocaptura'] ?? null,
                    'created_at' => $fechaActual,
                    'updated_at' => $fechaActual,
                ]);
                $insertados++;
            } catch (\Exception $e) {
                $errores[] = "Registro {$index}: Error de base de datos: " . $e->getMessage();
                \Log::error("Error al insertar auditoría en la base de datos:", ['registro' => $originalReg, 'error' => $e->getMessage()]);
            }
        }

        if ($insertados === 0) {
            \Log::warning("No se insertó ninguna auditoría en el endpoint registrar.", ['errores' => $errores]);
            return response()->json([
                'ok' => false,
                'mensaje' => "No se pudo registrar ninguna auditoría.",
                'errores' => $errores,
            ], 400);
        }

        // Actualizar updated_at de la sesión activa del lote del usuario para marcar actividad reciente
        if ($insertados > 0 && isset($userId)) {
            try {
                LoteCaptura::where('user_id', $userId)
                    ->where('estado', 'en_proceso')
                    ->update(['updated_at' => now()]);
            } catch (\Exception $e) {
                // Falla silenciosa si no hay sesión activa
            }
        }

        // \Log::info("Auditorías registradas exitosamente en el endpoint:", ['cantidad' => $insertados]);
        return response()->json([
            'ok' => true,
            'mensaje' => "Se registraron exitosamente $insertados auditorías.",
            'procesados' => $insertados,
            'errores' => $errores,
        ]);
    }

    /**
     * Cuenta el número total de páginas de un archivo PDF en el disco.
     */
    private function contarPaginasPdf($disco, $ruta)
    {
        try {
            $storage = Storage::disk($disco);
            if (!$storage->exists($ruta)) {
                return 0;
            }
            $pdfContenido = $storage->get($ruta);
            // Crear archivo temporal en el directorio temporal del sistema
            $tempFile = tempnam(sys_get_temp_dir(), 'pdf_count_');
            file_put_contents($tempFile, $pdfContenido);

            $pdf = new RotatableFpdi();
            $cantPaginas = $pdf->setSourceFile($tempFile);

            return (int) $cantPaginas;
        } catch (\Exception $e) {
            \Log::error("Error al contar páginas del PDF: " . $e->getMessage());
            return 0;
        } finally {
            if (isset($tempFile) && file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    // =========================================================
    // SESIONES ACTIVAS (API para VB.NET — reemplaza archivo .lock)
    // =========================================================

    /**
     * Registra o actualiza la sesión activa de un usuario desde la app de escritorio.
     * Se usa como heartbeat para saber quién está trabajando.
     */
    /**
     * Asegura que el usuario con el ID especificado existe en la base de datos.
     * Si no existe, lo crea automáticamente para evitar errores de integridad.
     */
    private function asegurarUsuarioExiste($userId, $datosComplementarios = [])
    {
        if (!$userId || (int) $userId <= 0) {
            return;
        }

        $userExists = User::where('id', $userId)->exists();
        if (!$userExists) {
            $username = trim(strtolower($datosComplementarios['user'] ?? ('usuario_' . $userId)));
            $nombre = trim($datosComplementarios['name'] ?? ('Usuario Autocreado ' . $userId));

            if (User::where('user', $username)->exists()) {
                $username = $username . '_' . time();
            }

            $email = $username . '@gmail.com';
            if (User::where('email', $email)->exists()) {
                $email = $username . '_' . time() . '@gmail.com';
            }

            User::forceCreate([
                'id' => $userId,
                'name' => $nombre,
                'user' => $username,
                'email' => $email,
                'password' => bcrypt('password123'),
                'estatus' => 1,
            ]);
        }
    }

    /**
     * Asegura que la delegación con el ID especificado existe en la base de datos.
     * Si no existe, la crea automáticamente.
     */
    private function asegurarDelegacionExiste($delegacionId, $datosComplementarios = [])
    {
        if (!$delegacionId || (int) $delegacionId <= 0) {
            return;
        }

        $delExists = Delegaciones::where('id', $delegacionId)->exists();
        if (!$delExists) {
            $nombre = $datosComplementarios['nombre'] ?? ('Delegación ' . $delegacionId);
            $clave = $datosComplementarios['clave'] ?? ('DEL_' . $delegacionId);

            if (Delegaciones::where('clave', $clave)->exists()) {
                $clave = $clave . '_' . time();
            }

            Delegaciones::forceCreate([
                'id' => $delegacionId,
                'nombre' => $nombre,
                'clave' => $clave,
                'estatus' => 1,
            ]);
        }
    }

    /**
     * Registra o actualiza la sesión activa de un usuario desde la app de escritorio (Actas).
     * Se usa como heartbeat para saber quién está trabajando.
     */
    public function registrarSesion(Request $request)
    {
        $userId = $request->input('user_id');
        $delegacionId = $request->input('delegacion_id');
        if (empty($delegacionId) || (int)$delegacionId <= 0) {
            $delegacionId = 1;
        }
        $pc = $request->input('pc');
        $directorio = strtolower($request->input('directorio'));
        $lote = $request->input('lote');
        $liberar = $request->input('liberar', false);
        $categoria = $request->input('categoria');
        $progresoArchivo = $request->input('progreso_archivo');

        if (!$userId) {
            return response()->json(['ok' => false, 'mensaje' => 'Se requiere user_id.'], 400);
        }

        if ($liberar) {
            ArchivoSesion::where('user_id', $userId)->where('estado', 'en_captura')->delete();
            app(IndicePdfLocalService::class)->liberarUsuario((int) $userId);
            return response()->json([
                'ok' => true,
                'mensaje' => 'Sesión de archivo liberada correctamente.',
            ]);
        }

        $rutaRelativa = $request->input('ruta_relativa');
        $rutaFinal = !empty($rutaRelativa) ? $rutaRelativa : ($directorio . '/' . $lote);
        $rutaHash = hash('sha256', (string) $rutaFinal);

        $this->asegurarUsuarioExiste($userId);
        if ($delegacionId) {
            $this->asegurarDelegacionExiste($delegacionId);
        }

        $resultado = DB::transaction(function () use ($userId, $directorio, $rutaFinal, $rutaHash, $delegacionId, $lote, $request) {
            ArchivoSesion::where('estado', 'en_captura')
                ->whereNotNull('expira_en')
                ->where('expira_en', '<', now())
                ->delete();

            $ocupante = ArchivoSesion::where('ruta_hash', $rutaHash)
                ->where('estado', 'en_captura')
                ->where('user_id', '!=', $userId)
                ->lockForUpdate()
                ->first();

            if ($ocupante) {
                $usuarioOcupante = User::find($ocupante->user_id);
                $nombreOcupante = $usuarioOcupante ? ($usuarioOcupante->name ?? $usuarioOcupante->user) : ('Usuario #' . $ocupante->user_id);
                return [
                    'ok' => false,
                    'mensaje' => "El archivo '{$lote}' ya está siendo trabajado por {$nombreOcupante}.",
                    'ocupado_por' => $nombreOcupante,
                    'ocupado_por_id' => $ocupante->user_id,
                ];
            }

            ArchivoSesion::where('user_id', $userId)->where('estado', 'en_captura')->delete();

            $sesion = ArchivoSesion::updateOrCreate(
                ['ruta_hash' => $rutaHash],
                [
                    'user_id'        => $userId,
                    'disco'          => $directorio ?: 'sellos',
                    'tipo_archivo'   => 'sellos',
                    'delegacion_id'  => $delegacionId,
                    'pc'             => $request->ip(),
                    'archivo_nombre' => $lote ?: basename((string) $rutaFinal),
                    'ruta_origen'    => (string) $rutaFinal,
                    'estado'         => 'en_captura',
                    'tomado_en'      => now(),
                    'expira_en'      => now()->addMinutes(15),
                    'completado_en'  => null,
                ]
            );

            return [
                'ok'        => true,
                'sesion_id' => $sesion->id,
                'mensaje'   => 'Sesión de archivo registrada correctamente.',
            ];
        });

        return response()->json($resultado, $resultado['ok'] ? 200 : 409);
    }

    /**
     * Obtiene la lista de usuarios con sesiones activas por archivo individual (archivos_sesiones).
     */
    public function obtenerSesiones(Request $request)
    {
        $sesionesUnificadas = ArchivoSesion::where('estado', 'en_captura')
            ->with(['usuario:id,name,user', 'delegacion:id,nombre,clave'])
            ->get()
            ->map(function ($s) {
                return [
                    'id'              => $s->id,
                    'user_id'         => $s->user_id,
                    'usuario'         => $s->usuario ? $s->usuario->name : null,
                    'nombre_usuario'  => $s->usuario ? $s->usuario->user : null,
                    'delegacion_id'   => $s->delegacion_id,
                    'delegacion'       => $s->delegacion ? $s->delegacion->nombre : null,
                    'directorio'       => $s->disco,
                    'lote'             => $s->archivo_nombre,
                    'pc'               => $s->pc,
                    'tomado_en'        => $s->tomado_en ? $s->tomado_en->toDateTimeString() : null,
                    'progreso_archivo' => $s->archivo_nombre,
                ];
            });

        return response()->json([
            'ok' => true,
            'sesiones' => $sesionesUnificadas,
        ]);
    }

    /**
     * Registra o actualiza la sesión activa de un capturista de libros.
     */
    public function registrarSesionLibros(Request $request)
    {
        $userId = $request->input('user_id');
        $pc = $request->input('pc');
        $directorio = strtolower($request->input('directorio'));
        $carpeta = $request->input('lote'); // Se recibe como lote pero se almacena en la columna carpeta
        $liberar = $request->input('liberar', false);

        if (!$userId) {
            return response()->json(['ok' => false, 'mensaje' => 'Se requiere user_id.'], 400);
        }

        if ($liberar) {
            LibrosSesion::where('user_id', $userId)->where('estado', 'en_proceso')->delete();
            return response()->json([
                'ok' => true,
                'mensaje' => 'Sesión liberada correctamente.',
            ]);
        }

        $rutaRelativa = $request->input('ruta_relativa');
        $rutaFinal = !empty($rutaRelativa) ? $rutaRelativa : $pc;

        // Asegurar que exista el usuario
        $this->asegurarUsuarioExiste($userId);

        // Transacción atómica con verificación de colisión
        $resultado = DB::transaction(function () use ($userId, $directorio, $rutaFinal, $carpeta, $pc) {
            // 1. Liberar automáticamente sesiones inactivas de este lote (más de 30 minutos sin actualizar)
            if ($directorio && $rutaFinal) {
                LibrosSesion::where('ruta_relativa', $rutaFinal)
                    ->where('disco', $directorio)
                    ->where('estado', 'en_proceso')
                    ->where('updated_at', '<', now()->subMinutes(30))
                    ->delete();

                // 2. Verificar si OTRO usuario ya tiene este lote/carpeta reservado
                $ocupante = LibrosSesion::where('ruta_relativa', $rutaFinal)
                    ->where('disco', $directorio)
                    ->where('estado', 'en_proceso')
                    ->where('user_id', '!=', $userId)
                    ->lockForUpdate()
                    ->first();

                if ($ocupante) {
                    // El lote ya está ocupado por otro usuario → RECHAZAR
                    $nombreOcupante = '';
                    $usuarioOcupante = User::find($ocupante->user_id);
                    if ($usuarioOcupante) {
                        $nombreOcupante = $usuarioOcupante->name ?? $usuarioOcupante->user ?? 'Usuario #' . $ocupante->user_id;
                    }
                    return [
                        'ok' => false,
                        'mensaje' => "El lote '{$carpeta}' ya está siendo trabajado por {$nombreOcupante}.",
                        'ocupado_por' => $nombreOcupante,
                        'ocupado_por_id' => $ocupante->user_id,
                    ];
                }
            }

            // 3. Limpiar sesiones previas del mismo usuario (un usuario solo puede tener 1 sesión activa)
            LibrosSesion::where('user_id', $userId)
                ->where('estado', 'en_proceso')
                ->delete();

            // 4. Crear la nueva sesión inmediatamente en libros_sesiones
            $sesion = LibrosSesion::create([
                'user_id' => $userId,
                'estado' => 'en_proceso',
                'disco' => $directorio ?? '',
                'carpeta' => $carpeta ?? '',
                'ruta_relativa' => $rutaFinal ?? '',
                'pc' => $pc,
                'tomado_en' => now(),
            ]);

            return [
                'ok' => true,
                'sesion_id' => $sesion->id,
                'mensaje' => 'Sesión registrada correctamente.',
            ];
        });

        $statusCode = $resultado['ok'] ? 200 : 409; // 409 = Conflicto
        return response()->json($resultado, $statusCode);
    }

    /**
     * Obtiene la lista de usuarios con sesiones activas de libros (en_proceso).
     */
    public function obtenerSesionesLibros(Request $request)
    {
        $sesiones = LibrosSesion::where('estado', 'en_proceso')
            ->with(['usuario:id,name,user'])
            ->get()
            ->map(function ($lote) {
                return [
                    'id' => $lote->id,
                    'user_id' => $lote->user_id,
                    'usuario' => $lote->usuario ? $lote->usuario->name : null,
                    'nombre_usuario' => $lote->usuario ? $lote->usuario->user : null,
                    'delegacion_id' => null,
                    'delegacion' => null,
                    'directorio' => $lote->disco,
                    'lote' => $lote->carpeta,
                    'pc' => $lote->ruta_relativa,
                    'tomado_en' => $lote->tomado_en ? $lote->tomado_en->toDateTimeString() : null,
                ];
            });

        return response()->json([
            'ok' => true,
            'sesiones' => $sesiones,
        ]);
    }

    /**
     * Obtiene el resumen de la jornada del usuario (conteo de archivos procesados hoy).
     */
    public function obtenerResumenDia($id)
    {
        try {
            // Contar registros de acciones de trabajo para el usuario hoy en capturas generales
            $hoy = now()->toDateString();
            $conteoCapturas = DB::table('auditoria_registros')
                ->where('user_id', $id)
                ->whereIn('accion', [
                    'Validado',
                    'Renombrar',
                    'Duplicar',
                    'Union',
                    'Dividir',
                    'Inconsistencia',
                    'MoverInconsistencia',
                    'Eliminado por Duplicado',
                    'Auto-Eliminado por Duplicado',
                    'Eliminado por Duplicado Local'
                ])
                ->where(function ($consulta) use ($hoy) {
                    $consulta->whereDate('fecha_hora', $hoy)
                        ->orWhereDate('created_at', $hoy);
                })
                ->count();

            // Contar registros de acciones de trabajo para el usuario hoy en notarias
            $conteoNotarias = DB::table('auditoria_notarias')
                ->where('user_id', $id)
                ->whereIn('accion', [
                    'Validado',
                    'Renombrar',
                    'Duplicar',
                    'Union',
                    'Dividir',
                    'Inconsistencia',
                    'MoverInconsistencia',
                    'Eliminado por Duplicado',
                    'Auto-Eliminado por Duplicado',
                    'Eliminado por Duplicado Local',
                    'Capturado'
                ])
                ->where(function ($consulta) use ($hoy) {
                    $consulta->whereDate('fecha_hora', $hoy)
                        ->orWhereDate('created_at', $hoy);
                })
                ->count();

            // Contar registros de acciones de trabajo para el usuario hoy en sellos
            $conteoSellos = DB::table('auditoria_sellos')
                ->where('user_id', $id)
                ->whereIn('accion', [
                    'Validado',
                    'Renombrar',
                    'Duplicar',
                    'Union',
                    'Dividir',
                    'Inconsistencia',
                    'MoverInconsistencia',
                    'Eliminado por Duplicado',
                    'Auto-Eliminado por Duplicado',
                    'Eliminado por Duplicado Local',
                    'Capturado',
                    'Recorte hojas',
                ])
                ->where(function ($consulta) use ($hoy) {
                    $consulta->whereDate('fecha_hora', $hoy)
                        ->orWhereDate('created_at', $hoy);
                })
                ->count();

            // Totalizar ambos conteos
            $conteo = $conteoCapturas + $conteoNotarias + $conteoSellos;

            // Mensajes variados motivacionales según el rendimiento
            if ($conteo <= 200) {
                $mensajes = [
                    "Buen esfuerzo el de hoy: :conteo archivos procesados. ¡Cada archivo cuenta! ✨",
                    "Hoy registraste :conteo archivos. ¡Sigue esforzándote para subir tu ritmo! 📈",
                    "Buen inicio de jornada, procesaste :conteo archivos. ¡Poco a poco se avanza! 👍"
                ];
            } elseif ($conteo <= 500) {
                $mensajes = [
                    "¡Buen ritmo! Hoy procesaste :conteo archivos. ¡Vas por muy buen camino! 🚀",
                    "Completaste :conteo archivos hoy. ¡Excelente trabajo y dedicación! 👏",
                    "Hoy cerraste con :conteo archivos. ¡Buen esfuerzo en esta sesión! 💪"
                ];
            } elseif ($conteo <= 800) {
                $mensajes = [
                    "¡Increíble trabajo! Lograste procesar :conteo archivos hoy. ¡Tienes un gran ritmo! ⚡",
                    "¡Meta del día superada! Completaste :conteo archivos hoy. ¡Felicidades! 🎉",
                    "¡Qué gran desempeño! Hoy procesaste :conteo archivos. ¡Muchas gracias por tu dedicación! 🌟"
                ];
            } else {
                $mensajes = [
                    "¡Impresionante! Hoy procesaste :conteo archivos. ¡Eres una máquina de validar! 🏆",
                    "¡Nivel leyenda! Lograste :conteo archivos procesados hoy. ¡Rendimiento fuera de serie! 👑",
                    "¡Espectacular desempeño hoy con :conteo archivos! Tu productividad es asombrosa. 🚀🔥"
                ];
            }

            // Seleccionar mensaje aleatorio del rango correspondiente
            $mensajeBase = $mensajes[array_rand($mensajes)];
            $mensajeFinal = str_replace(':conteo', $conteo, $mensajeBase);

            return response()->json([
                'success' => true,
                'conteo' => $conteo,
                'mensaje' => $mensajeFinal
            ]);
        } catch (\Exception $excepcion) {
            return response()->json([
                'success' => false,
                'mensaje' => 'No se pudo obtener el resumen de hoy.'
            ], 500);
        }
    }
}

/**
 * Clase auxiliar para permitir la rotación de páginas en plantillas PDF importadas con FPDI.
 */
if (!class_exists('App\Http\Controllers\RotatableFpdi')) {
    class RotatableFpdi extends \setasign\Fpdi\Fpdi
    {
        public $angle = 0;

        public function Rotate($angle, $x = -1, $y = -1)
        {
            if ($x == -1)
                $x = $this->x;
            if ($y == -1)
                $y = $this->y;
            if ($this->angle != 0)
                $this->_out('Q');
            $this->angle = $angle;
            if ($angle != 0) {
                $angle *= M_PI / 180;
                $c = cos($angle);
                $s = sin($angle);
                $cx = $x * $this->k;
                $cy = ($this->h - $y) * $this->k;
                $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy));
            }
        }

        protected function _endpage()
        {
            if ($this->angle != 0) {
                $this->angle = 0;
                $this->_out('Q');
            }
            parent::_endpage();
        }
    }
}
