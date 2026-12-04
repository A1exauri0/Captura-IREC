<?php

namespace App\Http\Controllers;

use App\Models\ArchivoMuestreo;
use App\Models\CatalogoInconsistencia;
use App\Models\ControlMuestreo;
use App\Models\User;
use App\Services\PdfCacheService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MuestreoController extends Controller
{
    /**
     * Calcula la fecha laboral de un registro según su fecha_hora y turno
     * (idéntico al criterio de productividad: turnos nocturnos antes de las 9:00 AM pertenecen al día laboral anterior).
     */
    public static function obtenerFechaLaboral(?string $fechaCompleta, ?string $turno = null): string
    {
        if (empty($fechaCompleta) || strlen($fechaCompleta) < 10) {
            return date('Y-m-d');
        }
        if (strlen($fechaCompleta) === 10) {
            return $fechaCompleta;
        }
        $ts = strtotime($fechaCompleta);
        if ($ts === false) {
            return date('Y-m-d');
        }

        $hora = (int) date('H', $ts);
        $esTurnoDia = $turno && (
            stripos($turno, 'matutino') !== false ||
            stripos($turno, 'vespertino') !== false ||
            stripos($turno, 'mixto') !== false ||
            stripos($turno, 'calidad') !== false ||
            stripos($turno, 'sabado') !== false ||
            stripos($turno, 'sábado') !== false ||
            stripos($turno, 'domingo') !== false
        );

        if (!$esTurnoDia && $hora < 9) {
            return date('Y-m-d', strtotime('-1 day', $ts));
        }

        return date('Y-m-d', $ts);
    }

    /**
     * Normaliza el nombre del turno para agrupar los muestreos consistentemente.
     */
    public static function normalizarTurno(?string $turno): string
    {
        $t = trim((string) $turno);
        if ($t === '') {
            return 'Matutino';
        }
        if (stripos($t, 'nocturno') !== false) {
            return 'Nocturno';
        }
        if (stripos($t, 'vespertino') !== false) {
            return 'Vespertino';
        }
        if (stripos($t, 'mixto') !== false) {
            return 'Mixto';
        }
        return ucfirst($t);
    }

    /**
     * Fórmula de tamaño de muestra con 96% de confianza y 5% de margen de error
     * (idéntica a GenerarMuestreoCommand de Stellum).
     */
    public static function calcularTamanoMuestra96(int $universo): int
    {
        if ($universo <= 0) {
            return 0;
        }
        $z = 2.0537489;
        $p = 0.5;
        $q = 0.5;
        $error = 0.05;

        $numerador = $universo * ($z * $z) * $p * $q;
        $denominador = (($error * $error) * ($universo - 1)) + (($z * $z) * $p * $q);
        $muestra = $denominador > 0 ? (int) ceil($numerador / $denominador) : 1;

        return min($universo, max(1, $muestra));
    }

    /**
     * Regla 95% de confianza / 4% de margen de error:
     * muestra representativa fija de 591 archivos PDF (o el total del universo si hay menos de 591).
     */
    public static function calcularTamanoMuestra95E4(int $universo): int
    {
        if ($universo <= 0) {
            return 0;
        }
        return min($universo, 591);
    }

    /**
     * Calcula tamaño de muestra y errores permitidos según la regla seleccionada.
     */
    public static function calcularMetricasRegla(int $universo, string $regla = 'confianza_95_e4'): array
    {
        if ($universo <= 0) {
            return ['muestra' => 0, 'errores_permitidos' => 0];
        }

        return match ($regla) {
            /* Reglas anteriores deshabilitadas temporalmente (se deja por default 95% / 4% — 591 PDFs):
            'porcentaje_30' => [
                'muestra'            => max(1, (int) ceil($universo * 0.30)),
                'errores_permitidos' => (int) ceil(max(1, (int) ceil($universo * 0.30)) * 0.20),
            ],
            'porcentaje_50' => [
                'muestra'            => max(1, (int) ceil($universo * 0.50)),
                'errores_permitidos' => (int) ceil(max(1, (int) ceil($universo * 0.50)) * 0.10),
            ],
            'confianza_96' => [
                'muestra'            => self::calcularTamanoMuestra96($universo),
                'errores_permitidos' => (int) floor(self::calcularTamanoMuestra96($universo) * 0.05),
            ],
            */
            default => (function () use ($universo) { // confianza_95_e4
                $m = self::calcularTamanoMuestra95E4($universo);
                return [
                    'muestra'            => $m,
                    'errores_permitidos' => (int) floor($m * 0.04),
                ];
            })(),
        };
    }

    /**
     * Vista principal de Gestión de Muestreos (Por Hacer y Generados/Hechos).
     */
    /**
     * Determina si el usuario en sesión debe ver únicamente los lotes de su turno asignado.
     * Todas las cuentas con acceso al módulo de muestreo pueden ver los muestreos de todos los turnos.
     */
    private function obtenerRestriccionTurnoUsuario(): array
    {
        $usuario = Auth::user();
        $turnoUsuario = $usuario
            ? self::normalizarTurno($usuario->turnoRelacion?->nombre ?? $usuario->turno ?? 'Matutino')
            : 'Matutino';

        return [
            'restringir' => false,
            'turno'      => $turnoUsuario,
        ];
    }

    public function index(Request $request)
    {
        $restTurno = $this->obtenerRestriccionTurnoUsuario();
        $restringirPorTurno = $restTurno['restringir'];
        $turnoUsuario = $restTurno['turno'];

        // 1. Obtener muestreos ya generados (filtrados por turno del usuario salvo Admin/Estadísticas)
        $queryGenerados = ControlMuestreo::with('creador')
            ->orderByDesc('fecha_laboral')
            ->orderByDesc('id');
        if ($restringirPorTurno) {
            $queryGenerados->whereRaw('LOWER(turno) = ?', [strtolower($turnoUsuario)]);
        }
        $muestreosGenerados = $queryGenerados->get();

        // Sincronizar conteo real de revisados y errores desde archivos_muestreos (excluyendo error_valido = false y usuarios excluidos)
        if ($muestreosGenerados->isNotEmpty()) {
            $controlIds = $muestreosGenerados->pluck('id')->all();
            $usuariosExcluidos = ArchivoMuestreo::USUARIOS_EXCLUIDOS_MUESTREO;
            $statsReales = DB::table('archivos_muestreos')
                ->whereIn('control_muestreo_id', $controlIds)
                ->when(!empty($usuariosExcluidos), function ($q) use ($usuariosExcluidos) {
                    $q->where(function ($sub) use ($usuariosExcluidos) {
                        $sub->whereNull('capturista_id')->orWhereNotIn('capturista_id', $usuariosExcluidos);
                    })->where(function ($sub) use ($usuariosExcluidos) {
                        $sub->whereNull('calidad_user_id')->orWhereNotIn('calidad_user_id', $usuariosExcluidos);
                    });
                })
                ->selectRaw("
                    control_muestreo_id,
                    COUNT(*) as total_real,
                    SUM(CASE WHEN estado = 'completado' THEN 1 ELSE 0 END) as revisados_real,
                    SUM(CASE WHEN estado = 'completado' AND es_correcto = 0 AND (error_valido IS NULL OR error_valido = 1) THEN 1 ELSE 0 END) as errores_real
                ")
                ->groupBy('control_muestreo_id')
                ->get()
                ->keyBy('control_muestreo_id');

            foreach ($muestreosGenerados as $mg) {
                $st = $statsReales->get($mg->id);
                $totalReal = $st ? (int) $st->total_real : 0;
                $muestraReal = ($totalReal > 0 && $totalReal < (int) $mg->muestra) ? $totalReal : (int) $mg->muestra;
                $erroresPermReal = ($muestraReal !== (int) $mg->muestra)
                    ? (int) floor($muestraReal * 0.04)
                    : (int) $mg->errores_permitidos;
                $revReal = (int) ($st->revisados_real ?? 0);
                $errReal = (int) ($st->errores_real ?? 0);
                $alcanzoMax = ($erroresPermReal > 0) ? ($errReal >= $erroresPermReal) : ($errReal > 0);
                $estReal = 'en_proceso';
                if ($alcanzoMax) {
                    $estReal = 'rechazado';
                } elseif ($muestraReal > 0 && $revReal >= $muestraReal) {
                    $estReal = 'aprobado';
                }

                if (
                    (int) $mg->muestra !== $muestraReal
                    || (int) $mg->errores_permitidos !== $erroresPermReal
                    || (int) $mg->revisados !== $revReal
                    || (int) $mg->errores_detectados !== $errReal
                    || $mg->estado !== $estReal
                ) {
                    $mg->muestra = $muestraReal;
                    $mg->errores_permitidos = $erroresPermReal;
                    $mg->revisados = $revReal;
                    $mg->errores_detectados = $errReal;
                    $mg->estado = $estReal;
                    $mg->save();
                }
            }
        }

        // Conteo de muestreos ya generados por (fecha_laboral, turno) — se permite generar más de uno por lote de turno
        $conteoGeneradosPorLlave = [];
        foreach (ControlMuestreo::select('fecha_laboral', 'turno')->get() as $mg) {
            $kGen = $mg->fecha_laboral . '|' . strtolower(self::normalizarTurno((string) $mg->turno));
            $conteoGeneradosPorLlave[$kGen] = ($conteoGeneradosPorLlave[$kGen] ?? 0) + 1;
        }

        // 2. Agrupar lo trabajado en auditoria_sellos por Fecha Laboral + Turno (omitiendo PDFs marcados para rotación)
        $marcadosRotar = $this->obtenerMarcadosParaRotar();

        $usuariosExcluidos = ArchivoMuestreo::USUARIOS_EXCLUIDOS_MUESTREO;
        $registrosSellos = DB::table('auditoria_sellos as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->select(
                'a.id',
                'a.fecha_hora',
                DB::raw('COALESCE(NULLIF(a.turno, ""), NULLIF(u.turno, ""), "Matutino") as turno_raw'),
                'a.user_id',
                'u.name as usuario_nombre',
                'a.accion',
                'a.indice_pdf_id',
                'a.hash',
                'a.detalles'
            )
            ->whereIn(DB::raw('LOWER(a.accion)'), ['validado', 'renombrado'])
            ->when(!empty($usuariosExcluidos), function ($q) use ($usuariosExcluidos) {
                $q->where(function ($sub) use ($usuariosExcluidos) {
                    $sub->whereNull('a.user_id')->orWhereNotIn('a.user_id', $usuariosExcluidos);
                });
            })
            ->orderByDesc('a.fecha_hora')
            ->get();

        $gruposPorFechaTurno = [];
        foreach ($registrosSellos as $r) {
            if ($this->esRegistroMarcadoParaRotar($r, $marcadosRotar)) {
                continue;
            }
            $turnoNorm = self::normalizarTurno($r->turno_raw);
            if ($restringirPorTurno && strcasecmp($turnoNorm, $turnoUsuario) !== 0) {
                continue;
            }
            $fechaLab = self::obtenerFechaLaboral($r->fecha_hora, $turnoNorm);
            $key = $fechaLab . '|' . strtolower($turnoNorm);

            if (!isset($gruposPorFechaTurno[$key])) {
                $gruposPorFechaTurno[$key] = [
                    'fecha_laboral'       => $fechaLab,
                    'turno'               => $turnoNorm,
                    'universo'            => 0,
                    'validados'           => 0,
                    'renombrados'         => 0,
                    'capturistas'         => [],
                    'muestreos_generados' => (int) ($conteoGeneradosPorLlave[$key] ?? 0),
                ];
            }

            $gruposPorFechaTurno[$key]['universo']++;
            if (strtolower((string) $r->accion) === 'validado') {
                $gruposPorFechaTurno[$key]['validados']++;
            } else {
                $gruposPorFechaTurno[$key]['renombrados']++;
            }
            $nomCap = $r->usuario_nombre ?: ('Usuario #' . ($r->user_id ?: '?'));
            $gruposPorFechaTurno[$key]['capturistas'][$nomCap] = true;
        }

        $muestreosPorHacer = [];
        foreach ($gruposPorFechaTurno as $g) {
            $univ = $g['universo'];
            $g['capturistas'] = array_keys($g['capturistas']);
            $g['preview_reglas'] = [
                'confianza_95_e4' => self::calcularMetricasRegla($univ, 'confianza_95_e4'),
                // 'confianza_96'    => self::calcularMetricasRegla($univ, 'confianza_96'),
                // 'porcentaje_30'   => self::calcularMetricasRegla($univ, 'porcentaje_30'),
                // 'porcentaje_50'   => self::calcularMetricasRegla($univ, 'porcentaje_50'),
            ];
            $muestreosPorHacer[] = $g;
        }

        // Usuarios con rol Calidad o Validador - IREC (para asignación opcional de carga 100% o 50%)
        $usuariosCalidad = User::whereHas('roles', function ($q) {
            $q->whereIn('name', ['Calidad', 'Validador - IREC']);
        })
            ->where('estatus', 1)
            ->when(!empty($usuariosExcluidos), fn ($q) => $q->whereNotIn('id', $usuariosExcluidos))
            ->orderBy('name')
            ->get();

        return view('monitoreo.gestion_muestreo', compact(
            'muestreosPorHacer',
            'muestreosGenerados',
            'usuariosCalidad'
        ));
    }

    /**
     * Genera el muestreo de una Fecha Laboral + Turno aplicando la regla seleccionada
     * (96% Confianza, 30% Muestra o 50% Muestra) directamente en el controlador.
     */
    public function generar(Request $request)
    {
        $data = $request->validate([
            'fecha_laboral'     => 'required|date_format:Y-m-d',
            'turno'             => 'required|string|max:60',
            'regla'             => 'nullable|in:confianza_95_e4', // ,confianza_96,porcentaje_30,porcentaje_50
            'usuarios_normales' => 'nullable|array',
            'usuarios_medios'   => 'nullable|array',
        ]);

        $fechaObjetivo = $data['fecha_laboral'];
        $turnoObjetivo = self::normalizarTurno($data['turno']);
        $regla = $data['regla'] ?? 'confianza_95_e4';

        $restTurno = $this->obtenerRestriccionTurnoUsuario();
        if ($restTurno['restringir'] && strcasecmp($turnoObjetivo, $restTurno['turno']) !== 0) {
            return back()->with('error', "Solo puedes generar muestreos de tu turno asignado ({$restTurno['turno']}).");
        }

        // Bloquear generación de muestreos del día en curso o fechas futuras: solo días anteriores
        if ($fechaObjetivo >= date('Y-m-d')) {
            return back()->with('error', "No se puede generar el muestreo del día en curso ({$fechaObjetivo}). Solo se permiten lotes de días anteriores.");
        }

        // Obtener los registros de auditoria_sellos correspondientes a esa Fecha Laboral y Turno
        // (omitiendo los PDFs marcados para rotación en solicitudes_rotacion o auditoria_sellos)
        $marcadosRotar = $this->obtenerMarcadosParaRotar();
        $fechaMin = date('Y-m-d 00:00:00', strtotime('-1 day', strtotime($fechaObjetivo)));
        $fechaMax = date('Y-m-d 23:59:59', strtotime('+1 day', strtotime($fechaObjetivo)));

        $usuariosExcluidos = ArchivoMuestreo::USUARIOS_EXCLUIDOS_MUESTREO;
        $candidatos = DB::table('auditoria_sellos as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->select(
                'a.id',
                'a.fecha_hora',
                DB::raw('COALESCE(NULLIF(a.turno, ""), NULLIF(u.turno, ""), "Matutino") as turno_raw'),
                'a.user_id',
                'a.delegacion_id',
                'a.indice_pdf_id',
                'a.ruta_origen',
                'a.ruta',
                'a.archivo_original',
                'a.archivo_nuevo',
                'a.paginas',
                'a.hash',
                'a.detalles'
            )
            ->whereIn(DB::raw('LOWER(a.accion)'), ['validado', 'renombrado'])
            ->when(!empty($usuariosExcluidos), function ($q) use ($usuariosExcluidos) {
                $q->where(function ($sub) use ($usuariosExcluidos) {
                    $sub->whereNull('a.user_id')->orWhereNotIn('a.user_id', $usuariosExcluidos);
                });
            })
            ->where('a.fecha_hora', '>=', $fechaMin)
            ->where('a.fecha_hora', '<=', $fechaMax)
            ->orderBy('a.id', 'asc')
            ->get()
            ->filter(function ($r) use ($fechaObjetivo, $turnoObjetivo, $marcadosRotar) {
                if ($this->esRegistroMarcadoParaRotar($r, $marcadosRotar)) {
                    return false;
                }
                $tNorm = self::normalizarTurno($r->turno_raw);
                $fLab = self::obtenerFechaLaboral($r->fecha_hora, $tNorm);
                return $fLab === $fechaObjetivo && strcasecmp($tNorm, $turnoObjetivo) === 0;
            })
            ->values()
            ->all();

        $universoTotal = count($candidatos);
        if ($universoTotal === 0) {
            return back()->with('error', "No se encontraron registros capturados para {$fechaObjetivo} ({$turnoObjetivo}).");
        }

        // Selección aleatoria según la regla activa por default (95% Confianza / 4% Error — 591 PDFs)
        $seleccionados = [];
        /* Reglas anteriores comentadas temporalmente:
        if ($regla === 'porcentaje_30' || $regla === 'porcentaje_50') {
            $porcentaje = ($regla === 'porcentaje_30') ? 0.30 : 0.50;
            foreach (array_chunk($candidatos, 100) as $bloque) {
                $cantidadTomar = max(1, (int) ceil(count($bloque) * $porcentaje));
                shuffle($bloque);
                $sub = array_slice($bloque, 0, $cantidadTomar);
                usort($sub, fn ($a, $b) => $a->id <=> $b->id);
                foreach ($sub as $item) {
                    $seleccionados[] = $item;
                }
            }
            $tamanoMuestra = count($seleccionados);
            $margenError = ($regla === 'porcentaje_30') ? 0.20 : 0.10;
            $erroresPermitidos = (int) ceil($tamanoMuestra * $margenError);
        } elseif ($regla === 'confianza_96') {
            // confianza_96: Reservoir / muestra aleatoria uniforme con Z=2.0537489, E=0.05
            $tamanoMuestra = self::calcularTamanoMuestra96($universoTotal);
            $copia = $candidatos;
            shuffle($copia);
            $seleccionados = array_slice($copia, 0, $tamanoMuestra);
            usort($seleccionados, fn ($a, $b) => $a->id <=> $b->id);
            $erroresPermitidos = (int) floor($tamanoMuestra * 0.05);
        } else {
        */
        // 95% de confianza / 4% de margen de error (muestra representativa fija de 591 PDFs)
        $tamanoMuestra = self::calcularTamanoMuestra95E4($universoTotal);
        $copia = $candidatos;
        shuffle($copia);
        $seleccionados = array_slice($copia, 0, $tamanoMuestra);
        usort($seleccionados, fn ($a, $b) => $a->id <=> $b->id);
        $erroresPermitidos = (int) floor($tamanoMuestra * 0.04);
        // }

        // Distribución entre usuarios de Calidad (100% y 50% carga) o libre (null) si no se seleccionaron
        $usuariosNormales = array_values(array_diff(
            array_filter(array_map('intval', $data['usuarios_normales'] ?? [])),
            $usuariosExcluidos
        ));
        $usuariosMedios = array_values(array_diff(
            array_values(array_filter(array_map('intval', $data['usuarios_medios'] ?? []))),
            $usuariosNormales,
            $usuariosExcluidos
        ));
        $asignaciones = $this->distribuirMuestra($seleccionados, $usuariosNormales, $usuariosMedios);

        $ahora = now();
        DB::transaction(function () use (
            $fechaObjetivo,
            $turnoObjetivo,
            $regla,
            $universoTotal,
            $tamanoMuestra,
            $erroresPermitidos,
            $asignaciones,
            $ahora
        ) {
            $control = ControlMuestreo::create([
                'fecha_laboral'      => $fechaObjetivo,
                'turno'              => $turnoObjetivo,
                'tipo_documento'     => 'sellos',
                'regla'              => $regla,
                'universo'           => $universoTotal,
                'muestra'            => $tamanoMuestra,
                'errores_permitidos' => $erroresPermitidos,
                'revisados'          => 0,
                'errores_detectados' => 0,
                'estado'             => 'en_proceso',
                'generado_por'       => Auth::id(),
            ]);

            $filas = [];
            foreach ($asignaciones as $asig) {
                $r = $asig['registro'];
                $origLimpio = preg_replace('/\.pdf$/i', '', (string) $r->archivo_original);
                $capLimpio  = preg_replace('/\.pdf$/i', '', (string) ($r->archivo_nuevo ?: $r->archivo_original));
                $filas[] = [
                    'control_muestreo_id' => $control->id,
                    'auditoria_sello_id'  => $r->id,
                    'indice_pdf_id'       => $r->indice_pdf_id,
                    'delegacion_id'       => $r->delegacion_id,
                    'ruta_origen'         => $r->ruta_origen ?: $r->ruta,
                    'archivo_original'    => $origLimpio,
                    'archivo_capturado'   => $capLimpio,
                    'archivo_muestreo'    => null,
                    'accion_muestreo'     => null,
                    'paginas'             => (int) ($r->paginas ?: 1),
                    'hash'                => $r->hash,
                    'capturista_id'       => $r->user_id,
                    'calidad_user_id'     => $asig['calidad_user_id'],
                    'estado'              => 'pendiente',
                    'es_correcto'         => null,
                    'detalles'            => null,
                    'created_at'          => $ahora,
                    'updated_at'          => $ahora,
                ];
            }

            foreach (array_chunk($filas, 500) as $chunk) {
                ArchivoMuestreo::insert($chunk);
            }
        });

        return back()->with('success', "Muestreo generado correctamente para {$fechaObjetivo} ({$turnoObjetivo}): {$tamanoMuestra} archivos de un universo de {$universoTotal} (límite de errores: {$erroresPermitidos}).");
    }

    /**
     * Devuelve en JSON el listado de archivos de un muestreo para su inspección en modal.
     */
    public function detalle(int $id)
    {
        $control = ControlMuestreo::findOrFail($id);
        $restTurno = $this->obtenerRestriccionTurnoUsuario();
        if ($restTurno['restringir'] && strcasecmp(self::normalizarTurno((string) $control->turno), $restTurno['turno']) !== 0) {
            abort(403, 'Este lote de muestreo pertenece a otro turno.');
        }
        $relaciones = [
            'capturista:id,name,user',
            'revisorCalidad:id,name,user',
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('archivos_muestreos', 'error_valido_por')) {
            $relaciones[] = 'validadorSuperior:id,name,user';
        }

        $archivos = ArchivoMuestreo::with($relaciones)
            ->where('control_muestreo_id', $control->id)
            ->orderBy('id')
            ->get()
            ->map(function (ArchivoMuestreo $a) {
                $a->setAttribute('url_pdf', route('admin.muestreo.ver_pdf', $a->id));
                return $a;
            });

        return response()->json([
            'ok'       => true,
            'control'  => $control,
            'archivos' => $archivos,
        ]);
    }

    /**
     * Marca si un error detectado en un registro de muestreo es válido (true), erróneo (false) o sin revisar (null).
     */
    public function marcarErrorValido(Request $request, int $id)
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['Validador - IREC', 'Calidad', 'superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']),
            403
        );

        $item = ArchivoMuestreo::with('controlMuestreo')->findOrFail($id);
        if ($item->controlMuestreo) {
            $restTurno = $this->obtenerRestriccionTurnoUsuario();
            if ($restTurno['restringir'] && strcasecmp(self::normalizarTurno((string) $item->controlMuestreo->turno), $restTurno['turno']) !== 0) {
                abort(403, 'Este lote de muestreo pertenece a otro turno.');
            }
        }

        $data = $request->validate([
            'error_valido'            => 'nullable|boolean',
            'comentario_error_valido' => 'nullable|string|max:1000',
        ]);

        $item->error_valido = array_key_exists('error_valido', $data) && $data['error_valido'] !== null
            ? (bool) $data['error_valido']
            : null;

        if (\Illuminate\Support\Facades\Schema::hasColumn('archivos_muestreos', 'comentario_error_valido')) {
            if ($item->error_valido === null) {
                $item->comentario_error_valido = null;
            } elseif (array_key_exists('comentario_error_valido', $data)) {
                $comRaw = trim((string) ($data['comentario_error_valido'] ?? ''));
                $item->comentario_error_valido = $comRaw !== '' ? $comRaw : null;
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('archivos_muestreos', 'error_valido_por')) {
            $item->error_valido_por = (int) $usuario->id;
        }

        $item->save();

        // Recalcular errores_detectados y estado del ControlMuestreo al marcar error como válido o erróneo
        $ctrl = $item->controlMuestreo;
        if ($ctrl) {
            $revisados = ArchivoMuestreo::where('control_muestreo_id', $ctrl->id)
                ->where('estado', 'completado')
                ->count();
            $errores = ArchivoMuestreo::where('control_muestreo_id', $ctrl->id)
                ->where('estado', 'completado')
                ->where('es_correcto', false)
                ->where(function ($q) {
                    $q->whereNull('error_valido')->orWhere('error_valido', true);
                })
                ->count();
            $alcanzoMax = ($ctrl->errores_permitidos > 0) ? ($errores >= $ctrl->errores_permitidos) : ($errores > 0);
            $nuevoEstado = 'en_proceso';
            if ($alcanzoMax) {
                $nuevoEstado = 'rechazado';
            } elseif ($ctrl->muestra > 0 && $revisados >= $ctrl->muestra) {
                $nuevoEstado = 'aprobado';
            }
            $ctrl->update([
                'revisados'          => $revisados,
                'errores_detectados' => $errores,
                'estado'             => $nuevoEstado,
            ]);
        }

        return response()->json([
            'ok'                      => true,
            'id'                      => $item->id,
            'error_valido'            => $item->error_valido,
            'comentario_error_valido' => $item->comentario_error_valido ?? null,
            'error_valido_por'        => $item->error_valido_por ?? null,
            'validador_superior'      => [
                'id'   => $usuario->id,
                'name' => $usuario->name,
                'user' => $usuario->user,
            ],
            'errores_detectados'      => $ctrl ? (int) $ctrl->errores_detectados : null,
            'estado_control'          => $ctrl ? $ctrl->estado : null,
        ]);
    }

    /**
     * Elimina un muestreo para poder regenerarlo con otra regla si aún se requiere.
     */
    public function destroy(int $id)
    {
        $control = ControlMuestreo::findOrFail($id);
        $restTurno = $this->obtenerRestriccionTurnoUsuario();
        if ($restTurno['restringir'] && strcasecmp(self::normalizarTurno((string) $control->turno), $restTurno['turno']) !== 0) {
            abort(403, 'Este lote de muestreo pertenece a otro turno.');
        }
        $info = "{$control->fecha_laboral} ({$control->turno})";
        $control->delete();

        return back()->with('success', "Muestreo de {$info} eliminado correctamente.");
    }

    /**
     * Distribuye los registros seleccionados entre usuarios de Calidad con carga 100% y 50%
     * (idéntico al método distribuir de GenerarMuestreoCommand en Stellum).
     */
    private function distribuirMuestra(array $registros, array $normalUsers, array $medioUsers): array
    {
        $resultado = [];
        $total = count($registros);

        if (empty($normalUsers) && empty($medioUsers)) {
            foreach ($registros as $reg) {
                $resultado[] = ['registro' => $reg, 'calidad_user_id' => null];
            }
            return $resultado;
        }

        $totalWeight = (count($normalUsers) * 1.0) + (count($medioUsers) * 0.5);
        if ($totalWeight <= 0) {
            foreach ($registros as $reg) {
                $resultado[] = ['registro' => $reg, 'calidad_user_id' => null];
            }
            return $resultado;
        }

        $unit = $total / $totalWeight;
        $cuotas = [];
        foreach ($normalUsers as $uid) {
            $cuotas[$uid] = (int) floor($unit * 1.0);
        }
        foreach ($medioUsers as $uid) {
            $cuotas[$uid] = (int) floor($unit * 0.5);
        }

        $residuo = $total - array_sum($cuotas);
        $ordenPrioridad = array_merge($normalUsers, $medioUsers);
        $numUsuarios = count($ordenPrioridad);
        $idx = 0;

        while ($residuo > 0 && $numUsuarios > 0) {
            $uid = $ordenPrioridad[$idx % $numUsuarios];
            $cuotas[$uid]++;
            $residuo--;
            $idx++;
        }

        $cursor = 0;
        foreach ($cuotas as $uid => $cantidad) {
            for ($i = 0; $i < $cantidad; $i++) {
                if ($cursor < $total) {
                    $resultado[] = [
                        'registro'        => $registros[$cursor],
                        'calidad_user_id' => $uid,
                    ];
                    $cursor++;
                }
            }
        }

        return $resultado;
    }

    /**
     * Vista minimalista de "Trabajar muestreo" (✅ / ❌) para Validador - IREC, Calidad y Administradores.
     */
    public function vistaValidador()
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['Validador - IREC', 'Calidad', 'superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']),
            403,
            'Acceso exclusivo para Validador - IREC, Calidad y Administración.'
        );

        $todosMotivos = CatalogoInconsistencia::where('activo', true)
            ->orderBy('codigo')
            ->get(['codigo', 'tipo', 'motivo_rechazo', 'accion_correctiva']);

        $motivosIndexacion = $todosMotivos->where('tipo', 'indexacion')->values();
        $motivosImagenes   = $todosMotivos->where('tipo', 'imagenes')->values();

        return view('calidad.validador_muestreo', compact('motivosIndexacion', 'motivosImagenes'));
    }

    /**
     * Asigna de forma atómica y concurrente el siguiente ArchivoMuestreo pendiente al validador en sesión.
     * Permite que varios usuarios trabajen el mismo muestreo a la vez sin colisionar en el mismo PDF.
     */
    public function siguienteArchivoValidador(Request $request)
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['Validador - IREC', 'Calidad', 'superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']),
            403
        );

        $userId = (int) $usuario->id;
        $turnoUsuario = self::normalizarTurno($usuario->turnoRelacion?->nombre ?? $usuario->turno ?? 'Matutino');
        $restringirPorTurno = false;

        // Liberar archivos tomados que lleven más de 30 minutos inactivos para que otro validador pueda tomarlos
        ArchivoMuestreo::where('estado', 'en_captura')
            ->whereNotNull('tomado_en')
            ->where('tomado_en', '<', now()->subMinutes(30))
            ->update([
                'estado'          => 'pendiente',
                'calidad_user_id' => null,
                'tomado_en'       => null,
            ]);

        $lock = Cache::lock('validador_muestreo_asignar_lock', 10);
        $item = $lock->block(6, function () use ($userId, $turnoUsuario, $restringirPorTurno) {
            return DB::transaction(function () use ($userId, $turnoUsuario, $restringirPorTurno) {
                // 0. Liberar cualquier sesión en_captura de muestreos que ya finalizaron (aprobado / rechazado)
                ArchivoMuestreo::where('estado', 'en_captura')
                    ->whereHas('controlMuestreo', function ($q) {
                        $q->whereNotIn('estado', ['pendiente', 'en_proceso']);
                    })
                    ->update([
                        'estado'    => 'pendiente',
                        'tomado_en' => null,
                    ]);

                // 1. Determinar estrictamente el PRIMER muestreo activo más antiguo del TURNO del validador
                // (Matutino solo trabaja lotes Matutino; Vespertino solo trabaja lotes Vespertino).
                $queryControl = ControlMuestreo::whereIn('estado', ['pendiente', 'en_proceso'])
                    ->orderBy('fecha_laboral', 'asc')
                    ->orderBy('id', 'asc');

                if ($restringirPorTurno) {
                    $queryControl->whereRaw('LOWER(turno) = ?', [strtolower($turnoUsuario)]);
                }

                $primerControlActivo = $queryControl->lockForUpdate()->first();

                if (!$primerControlActivo) {
                    return null;
                }

                // 2. Reanudar si este validador ya tiene un archivo en_captura dentro de ESTE primer muestreo activo
                $actual = ArchivoMuestreo::with(['controlMuestreo', 'delegacion:id,nombre'])
                    ->where('control_muestreo_id', $primerControlActivo->id)
                    ->where('calidad_user_id', $userId)
                    ->where('estado', 'en_captura')
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->first();

                if ($actual) {
                    $actual->update(['tomado_en' => now()]);
                    return $actual;
                }

                // 3. Tomar el siguiente archivo pendiente exclusivamente de ESTE primer muestreo activo
                $siguiente = ArchivoMuestreo::with(['controlMuestreo', 'delegacion:id,nombre'])
                    ->where('control_muestreo_id', $primerControlActivo->id)
                    ->where('estado', 'pendiente')
                    ->where(function ($q) use ($userId) {
                        $q->where('calidad_user_id', $userId)
                          ->orWhereNull('calidad_user_id');
                    })
                    ->orderByRaw('CASE WHEN calidad_user_id = ? THEN 0 ELSE 1 END', [$userId])
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->first();

                if (!$siguiente) {
                    return null;
                }

                $siguiente->update([
                    'estado'          => 'en_captura',
                    'calidad_user_id' => $userId,
                    'tomado_en'       => now(),
                ]);

                if ($primerControlActivo->estado === 'pendiente') {
                    $primerControlActivo->update(['estado' => 'en_proceso']);
                }

                return $siguiente->fresh(['controlMuestreo', 'delegacion:id,nombre']);
            });
        });

        if (!$item) {
            return response()->json([
                'ok'      => false,
                'vacio'   => true,
                'mensaje' => $restringirPorTurno
                    ? "No hay archivos pendientes de muestreo para el turno {$turnoUsuario} en este momento."
                    : 'No hay archivos pendientes de muestreo en este momento.',
            ]);
        }

        $ctrl = $item->controlMuestreo;
        $validadoresActivos = ArchivoMuestreo::where('control_muestreo_id', $item->control_muestreo_id)
            ->where('estado', 'en_captura')
            ->distinct('calidad_user_id')
            ->count('calidad_user_id');

        return response()->json([
            'ok'      => true,
            'archivo' => [
                'id'                 => $item->id,
                'indice_pdf_id'      => $item->indice_pdf_id,
                'ruta_origen'        => $item->ruta_origen,
                'archivo_original'   => $item->archivo_original,
                'archivo_capturado'  => $item->archivo_capturado,
                'delegacion'         => $item->delegacion?->nombre ?? 'Sin delegación',
                'paginas'            => (int) ($item->paginas ?: 1),
                'url_pdf'            => route('validador.muestreo.ver_pdf', $item->id),
            ],
            'muestreo' => $ctrl ? [
                'id'                  => $ctrl->id,
                'folio'               => $ctrl->folio,
                'fecha_laboral'       => $ctrl->fecha_laboral,
                'turno'               => $ctrl->turno,
                'regla'               => $ctrl->regla,
                'muestra'             => (int) $ctrl->muestra,
                'revisados'           => (int) $ctrl->revisados,
                'errores_detectados'  => (int) $ctrl->errores_detectados,
                'errores_permitidos'  => (int) $ctrl->errores_permitidos,
                'validadores_activos' => $validadoresActivos,
            ] : null,
        ]);
    }

    /**
     * Registra el dictamen dual (Indexación: ✅/❌ + campos mal | Imágenes: ✅/❌ + errores por página) de un ArchivoMuestreo.
     */
    public function dictaminarArchivoValidador(Request $request, int $id)
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['Validador - IREC', 'Calidad', 'superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']),
            403
        );

        $data = $request->validate([
            'indexacion_estado'         => 'required|in:correcto,incorrecto',
            'indexacion_motivo'         => 'required_if:indexacion_estado,incorrecto|nullable|string|max:30',
            'indexacion_campos_mal'     => 'nullable|array',
            'indexacion_campos_mal.*'   => 'string|max:40',
            'imagenes_estado'           => 'required|in:correcto,incorrecto',
            'imagenes_motivo'           => 'nullable|string|max:30',
            'imagenes_errores'          => 'nullable|array',
            'imagenes_errores.*.pagina' => 'required_with:imagenes_errores|integer|min:1|max:9999',
            'imagenes_errores.*.codigo' => 'required_with:imagenes_errores|string|max:30',
        ]);

        $idxOk = ($data['indexacion_estado'] === 'correcto');
        $imgOk = ($data['imagenes_estado'] === 'correcto');

        $imagenesErrores = $data['imagenes_errores'] ?? [];
        if (!$imgOk && empty($imagenesErrores) && empty($data['imagenes_motivo'])) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'Debes indicar al menos una página y su motivo de error en Imágenes.',
            ], 422);
        }

        $resolverMotivo = static function (?string $codigo): string {
            $cod = strtoupper(trim((string) $codigo));
            $cat = CatalogoInconsistencia::where('codigo', $cod)->first();
            return $cat ? "{$cat->codigo} — {$cat->motivo_rechazo}" : $cod;
        };

        if ($idxOk) {
            $txtIdx = '✅ Correcto';
        } else {
            $motIdx = $resolverMotivo($data['indexacion_motivo'] ?? 'EI');
            $camposMal = array_values(array_unique(array_filter(array_map('trim', $data['indexacion_campos_mal'] ?? []))));
            $txtIdx = '❌ ' . $motIdx . (!empty($camposMal) ? (' (Campos mal: ' . implode(', ', $camposMal) . ')') : '');
        }

        $resumenCtrl = DB::transaction(function () use (
            $id,
            $usuario,
            $idxOk,
            $imgOk,
            $txtIdx,
            $imagenesErrores,
            $data,
            $resolverMotivo
        ) {
            $item = ArchivoMuestreo::with('controlMuestreo')->lockForUpdate()->findOrFail($id);

            // Verificar si este PDF ya fue marcado para rotar por el capturista (solicitudes_rotacion o auditoria_sellos)
            $yaMarcadoParaRotar = false;
            $indicePdfId = $item->indice_pdf_id ? (int) $item->indice_pdf_id : null;
            $hashPdf = trim((string) ($item->hash ?? ''));

            if (\Illuminate\Support\Facades\Schema::hasTable('solicitudes_rotacion') && ($indicePdfId || $hashPdf !== '')) {
                $yaMarcadoParaRotar = DB::table('solicitudes_rotacion')
                    ->where('estado', '!=', 'rechazada')
                    ->where(function ($q) use ($indicePdfId, $hashPdf) {
                        if ($indicePdfId) {
                            $q->where('indice_pdf_id', $indicePdfId);
                        }
                        if ($hashPdf !== '') {
                            $q->orWhere('hash_anterior', $hashPdf)
                              ->orWhere('hash_nuevo', $hashPdf);
                        }
                    })
                    ->exists();
            }

            if (!$yaMarcadoParaRotar && ($item->auditoria_sello_id || $indicePdfId)) {
                $yaMarcadoParaRotar = DB::table('auditoria_sellos')
                    ->where(function ($q) use ($item, $indicePdfId) {
                        if ($item->auditoria_sello_id) {
                            $q->where('id', $item->auditoria_sello_id);
                        }
                        if ($indicePdfId) {
                            $q->orWhere('indice_pdf_id', $indicePdfId);
                        }
                    })
                    ->where(function ($q) {
                        $q->whereRaw("LOWER(COALESCE(accion, '')) LIKE '%rotar%'")
                          ->orWhereRaw("LOWER(COALESCE(detalles, '')) LIKE '%rotad%'")
                          ->orWhereRaw("LOWER(COALESCE(detalles, '')) LIKE '%rotac%'");
                    })
                    ->exists();
            }

            $tieneErrorRealImagen = false;
            $tieneSoloObservacion = false;

            if ($imgOk) {
                $txtImg = '✅ Correcto';
            } elseif (!empty($imagenesErrores)) {
                $partesImg = [];
                foreach ($imagenesErrores as $errImg) {
                    $pag = (int) ($errImg['pagina'] ?? 1);
                    $cod = strtoupper(trim((string) ($errImg['codigo'] ?? '')));
                    $mot = $resolverMotivo($cod);

                    // Regla 1: RI (REGISTRO INCOMPLETO) siempre es solo observación, nunca error real
                    // Regla 2: NR (NO SE ROTÓ LA HOJA) es solo observación si ya estaba marcado para rotar en BD
                    $esSoloObsItem = ($cod === 'RI') || ($cod === 'NR' && $yaMarcadoParaRotar);
                    if ($esSoloObsItem) {
                        $tieneSoloObservacion = true;
                        $notaObs = ($cod === 'NR') ? 'OBSERVACIÓN: ya marcado para rotar' : 'OBSERVACIÓN';
                        $partesImg[] = "Pág. {$pag}: {$mot} [{$notaObs}]";
                    } else {
                        $tieneErrorRealImagen = true;
                        $partesImg[] = "Pág. {$pag}: {$mot}";
                    }
                }
                $prefImg = $tieneErrorRealImagen ? '❌ ' : '📝 ';
                $txtImg = $prefImg . implode('; ', $partesImg);
            } else {
                $cod = strtoupper(trim((string) ($data['imagenes_motivo'] ?? '')));
                $mot = $resolverMotivo($cod);
                $esSoloObsItem = ($cod === 'RI') || ($cod === 'NR' && $yaMarcadoParaRotar);
                if ($esSoloObsItem) {
                    $tieneSoloObservacion = true;
                    $notaObs = ($cod === 'NR') ? 'OBSERVACIÓN: ya marcado para rotar' : 'OBSERVACIÓN';
                    $txtImg = "📝 {$mot} [{$notaObs}]";
                } else {
                    $tieneErrorRealImagen = true;
                    $txtImg = '❌ ' . $mot;
                }
            }

            $esCorrecto = ($idxOk && !$tieneErrorRealImagen);
            $accionMuestreo = !$esCorrecto
                ? 'rechazado'
                : ($tieneSoloObservacion ? 'observacion' : 'validado');
            $detalleFinal = "Indexación: {$txtIdx} | Imágenes: {$txtImg}";

            $item->update([
                'archivo_muestreo' => $item->archivo_capturado,
                'accion_muestreo'  => $accionMuestreo,
                'calidad_user_id'  => $usuario->id,
                'estado'           => 'completado',
                'es_correcto'      => $esCorrecto,
                'detalles'         => $detalleFinal,
                'completado_en'    => now(),
            ]);

            if (!$esCorrecto && $item->auditoria_sello_id) {
                $selloRow = DB::table('auditoria_sellos')->where('id', $item->auditoria_sello_id)->first();
                if ($selloRow) {
                    $detActual = trim((string) $selloRow->detalles);
                    $notaVal = "[RECHAZADO EN MUESTREO ({$usuario->name}): {$detalleFinal}]";
                    DB::table('auditoria_sellos')
                        ->where('id', $item->auditoria_sello_id)
                        ->update([
                            'revisar'           => true,
                            'decision_revision' => 'pendiente',
                            'detalles'          => trim($detActual . ' ' . $notaVal),
                            'updated_at'        => now(),
                        ]);
                }
            }

            $ctrl = $item->controlMuestreo;
            if ($ctrl) {
                $revisados = ArchivoMuestreo::where('control_muestreo_id', $ctrl->id)
                    ->where('estado', 'completado')
                    ->count();
                $errores = ArchivoMuestreo::where('control_muestreo_id', $ctrl->id)
                    ->where('estado', 'completado')
                    ->where('es_correcto', false)
                    ->where(function ($q) {
                        $q->whereNull('error_valido')->orWhere('error_valido', true);
                    })
                    ->count();

                $alcanzoMaxErrores = ($ctrl->errores_permitidos > 0)
                    ? ($errores >= $ctrl->errores_permitidos)
                    : ($errores > 0);

                $nuevoEstado = 'en_proceso';
                if ($alcanzoMaxErrores) {
                    $nuevoEstado = 'rechazado';
                } elseif ($revisados >= $ctrl->muestra) {
                    $nuevoEstado = 'aprobado';
                }

                $ctrl->update([
                    'revisados'          => $revisados,
                    'errores_detectados' => $errores,
                    'estado'             => $nuevoEstado,
                ]);

                // Si el muestreo finalizó (aprobado o rechazado por máximo de errores), liberar cualquier
                // archivo que otros validadores tuvieran abierto para que pasen de inmediato al siguiente muestreo.
                if (in_array($nuevoEstado, ['aprobado', 'rechazado'], true)) {
                    ArchivoMuestreo::where('control_muestreo_id', $ctrl->id)
                        ->where('estado', 'en_captura')
                        ->update([
                            'estado'    => 'pendiente',
                            'tomado_en' => null,
                        ]);
                }

                return [
                    'id'                 => $ctrl->id,
                    'folio'              => $ctrl->folio,
                    'revisados'          => $revisados,
                    'muestra'            => (int) $ctrl->muestra,
                    'errores_detectados' => $errores,
                    'errores_permitidos' => (int) $ctrl->errores_permitidos,
                    'estado'             => $nuevoEstado,
                    'finalizado'         => in_array($nuevoEstado, ['aprobado', 'rechazado'], true),
                ];
            }

            return null;
        });

        return response()->json([
            'ok'       => true,
            'correcto' => ($resumenCtrl['es_correcto'] ?? true),
            'muestreo' => $resumenCtrl,
            'mensaje'  => 'Validación registrada correctamente.',
        ]);
    }

    /**
     * Descarta un PDF pendiente/en_captura del muestreo actual y lo reemplaza por otro archivo aleatorio
     * del mismo día laboral y turno que no haya estado en el muestreo (ni omitido previamente).
     */
    public function omitirArchivoValidador(Request $request, int $id)
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['Validador - IREC', 'Calidad', 'superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']),
            403
        );

        $resultado = DB::transaction(function () use ($id) {
            $item = ArchivoMuestreo::with('controlMuestreo')->lockForUpdate()->findOrFail($id);

            $control = $item->controlMuestreo;
            if (!$control) {
                $item->delete();
                return [
                    'ok'          => true,
                    'reemplazado' => false,
                    'mensaje'     => 'Archivo omitido del muestreo.',
                ];
            }

            $cacheKey = 'muestreo_omitidos_' . $control->id;
            $omitidosPrev = \Illuminate\Support\Facades\Cache::get($cacheKey, ['ids' => [], 'hashes' => []]);
            $omitidosIds = array_map('intval', $omitidosPrev['ids'] ?? []);
            $omitidosHashes = array_filter(array_map('strval', $omitidosPrev['hashes'] ?? []));

            if ($item->auditoria_sello_id) {
                $omitidosIds[] = (int) $item->auditoria_sello_id;
            }
            if (!empty($item->hash)) {
                $omitidosHashes[] = strtolower(trim((string) $item->hash));
            }

            // Reunir todos los auditoria_sello_id y hashes ya incluidos en este muestreo
            $existentes = ArchivoMuestreo::where('control_muestreo_id', $control->id)
                ->get(['auditoria_sello_id', 'hash']);

            $idsExcluidos = array_fill_keys(array_unique(array_merge(
                $omitidosIds,
                $existentes->pluck('auditoria_sello_id')->filter()->map(fn ($v) => (int) $v)->all()
            )), true);

            $hashesExcluidos = array_fill_keys(array_unique(array_merge(
                $omitidosHashes,
                $existentes->pluck('hash')->filter()->map(fn ($v) => strtolower(trim((string) $v)))->all()
            )), true);

            // Buscar candidatos del mismo día laboral y turno que no estén en el muestreo ni marcados para rotar
            $fechaObjetivo = $control->fecha_laboral instanceof \Carbon\Carbon
                ? $control->fecha_laboral->format('Y-m-d')
                : substr((string) $control->fecha_laboral, 0, 10);
            $turnoObjetivo = self::normalizarTurno((string) $control->turno);
            $marcadosRotar = $this->obtenerMarcadosParaRotar();
            $fechaMin = date('Y-m-d 00:00:00', strtotime('-1 day', strtotime($fechaObjetivo)));
            $fechaMax = date('Y-m-d 23:59:59', strtotime('+1 day', strtotime($fechaObjetivo)));

            $usuariosExcluidos = ArchivoMuestreo::USUARIOS_EXCLUIDOS_MUESTREO;
            $candidatos = DB::table('auditoria_sellos as a')
                ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
                ->select(
                    'a.id',
                    'a.fecha_hora',
                    DB::raw('COALESCE(NULLIF(a.turno, ""), NULLIF(u.turno, ""), "Matutino") as turno_raw'),
                    'a.user_id',
                    'a.delegacion_id',
                    'a.indice_pdf_id',
                    'a.ruta_origen',
                    'a.ruta',
                    'a.archivo_original',
                    'a.archivo_nuevo',
                    'a.paginas',
                    'a.hash',
                    'a.detalles'
                )
                ->whereIn(DB::raw('LOWER(a.accion)'), ['validado', 'renombrado'])
                ->when(!empty($usuariosExcluidos), function ($q) use ($usuariosExcluidos) {
                    $q->where(function ($sub) use ($usuariosExcluidos) {
                        $sub->whereNull('a.user_id')->orWhereNotIn('a.user_id', $usuariosExcluidos);
                    });
                })
                ->where('a.fecha_hora', '>=', $fechaMin)
                ->where('a.fecha_hora', '<=', $fechaMax)
                ->get()
                ->filter(function ($r) use ($fechaObjetivo, $turnoObjetivo, $marcadosRotar, $idsExcluidos, $hashesExcluidos) {
                    if (isset($idsExcluidos[(int) $r->id])) {
                        return false;
                    }
                    $h = strtolower(trim((string) ($r->hash ?? '')));
                    if ($h !== '' && isset($hashesExcluidos[$h])) {
                        return false;
                    }
                    if ($this->esRegistroMarcadoParaRotar($r, $marcadosRotar)) {
                        return false;
                    }
                    $tNorm = self::normalizarTurno($r->turno_raw);
                    $fLab = self::obtenerFechaLaboral($r->fecha_hora, $tNorm);
                    return $fLab === $fechaObjetivo && strcasecmp($tNorm, $turnoObjetivo) === 0;
                })
                ->values()
                ->all();

            $calidadUserId = $item->calidad_user_id;
            $item->delete();

            \Illuminate\Support\Facades\Cache::put($cacheKey, [
                'ids'    => array_values(array_unique($omitidosIds)),
                'hashes' => array_values(array_unique($omitidosHashes)),
            ], now()->addDays(30));

            $reemplazado = false;
            $nuevoId = null;
            $nuevoArchivo = null;

            if (!empty($candidatos)) {
                $nuevoReg = $candidatos[array_rand($candidatos)];
                $origLimpio = preg_replace('/\.pdf$/i', '', (string) $nuevoReg->archivo_original);
                $capLimpio  = preg_replace('/\.pdf$/i', '', (string) ($nuevoReg->archivo_nuevo ?: $nuevoReg->archivo_original));

                $reemplazo = ArchivoMuestreo::create([
                    'control_muestreo_id' => $control->id,
                    'auditoria_sello_id'  => $nuevoReg->id,
                    'indice_pdf_id'       => $nuevoReg->indice_pdf_id,
                    'delegacion_id'       => $nuevoReg->delegacion_id,
                    'ruta_origen'         => $nuevoReg->ruta_origen ?: $nuevoReg->ruta,
                    'archivo_original'    => $origLimpio,
                    'archivo_capturado'   => $capLimpio,
                    'archivo_muestreo'    => null,
                    'accion_muestreo'     => null,
                    'paginas'             => (int) ($nuevoReg->paginas ?: 1),
                    'hash'                => $nuevoReg->hash,
                    'capturista_id'       => $nuevoReg->user_id,
                    'calidad_user_id'     => $calidadUserId,
                    'estado'              => 'pendiente',
                    'es_correcto'         => null,
                    'detalles'            => null,
                ]);

                $reemplazado = true;
                $nuevoId = $reemplazo->id;
                $nuevoArchivo = $capLimpio;
            } else {
                // Si ya no quedan candidatos disponibles para ese día/turno, ajustar el tamaño de la muestra
                $nuevoTotal = ArchivoMuestreo::where('control_muestreo_id', $control->id)->count();
                $control->muestra = $nuevoTotal;
                $control->errores_permitidos = (int) floor($nuevoTotal * 0.04);
            }

            // Recalcular progreso, errores y estado del muestreo (importante si el PDF omitido ya estaba dictaminado)
            $revisados = ArchivoMuestreo::where('control_muestreo_id', $control->id)
                ->where('estado', 'completado')
                ->count();
            $errores = ArchivoMuestreo::where('control_muestreo_id', $control->id)
                ->where('estado', 'completado')
                ->where('es_correcto', false)
                ->where(function ($q) {
                    $q->whereNull('error_valido')->orWhere('error_valido', true);
                })
                ->count();

            $alcanzoMaxErrores = ($control->errores_permitidos > 0)
                ? ($errores >= $control->errores_permitidos)
                : ($errores > 0);

            $nuevoEstado = 'en_proceso';
            if ($alcanzoMaxErrores) {
                $nuevoEstado = 'rechazado';
            } elseif ($control->muestra > 0 && $revisados >= $control->muestra) {
                $nuevoEstado = 'aprobado';
            }

            $control->revisados = $revisados;
            $control->errores_detectados = $errores;
            $control->estado = $nuevoEstado;
            $control->save();

            if ($reemplazado) {
                return [
                    'ok'            => true,
                    'reemplazado'   => true,
                    'nuevo_id'      => $nuevoId,
                    'nuevo_archivo' => $nuevoArchivo,
                    'mensaje'       => 'PDF omitido del muestreo y reemplazado automáticamente por otro archivo.',
                ];
            }

            return [
                'ok'          => true,
                'reemplazado' => false,
                'mensaje'     => 'PDF omitido del muestreo. No había más archivos disponibles de ese día/turno para reemplazarlo.',
            ];
        });

        if (empty($resultado['ok'])) {
            return response()->json($resultado, (int) ($resultado['status'] ?? 422));
        }

        return response()->json($resultado);
    }

    /**
     * Sirve el PDF del ArchivoMuestreo para el visor de la vista Validador - IREC
     * (intenta ruta directa VPN en servidor -> caché SSD / Stellum -> ruta física local).
     */
    public function verPdfValidador(int $id)
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['Validador - IREC', 'Calidad', 'superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS', 'Auditor', 'Estadísticas']),
            403
        );

        if (session()->isStarted()) {
            session()->save();
        }

        $item = ArchivoMuestreo::with('auditoriaSello:id,indice_pdf_id,ruta_origen,ruta')->findOrFail($id);
        $nombre = ($item->archivo_capturado ?: $item->archivo_original ?: ('muestreo_' . $item->id));
        if (!str_ends_with(strtolower($nombre), '.pdf')) {
            $nombre .= '.pdf';
        }
        $headers = [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . basename($nombre) . '"',
            'Cache-Control'       => 'private, max-age=300',
        ];

        // 1. Intentar ruta directa del servidor (VPN SMB con verificación rápida 150ms o ruta local)
        $rutaOrigen = $item->ruta_origen ?: $item->auditoriaSello?->ruta_origen ?: $item->auditoriaSello?->ruta;
        $rutaDirecta = $this->resolverRutaDirectaServidor($rutaOrigen);
        if ($rutaDirecta) {
            $headers['X-Pdf-Origen'] = 'vpn-directo-servidor';
            return response()->file($rutaDirecta, $headers);
        }

        // 2. Intentar desde caché local SSD / Stellum Bridge
        $indiceId = (int) ($item->indice_pdf_id ?: $item->auditoriaSello?->indice_pdf_id ?: 0);
        if ($indiceId > 0) {
            @set_time_limit(240);
            $cache = app(PdfCacheService::class);
            $res = $cache->asegurarEnCache($indiceId, 180);
            if (!empty($res['ok']) && !empty($res['path']) && is_file($res['path'])) {
                $headers['X-Pdf-Origen'] = 'stellum-cache';
                if (config('services.stellum_bridge.pdf_cache_xaccel', false)) {
                    $headers['X-Accel-Redirect'] = '/_internal_pdf_cache/' . $indiceId . '.pdf';
                    return response('', 200, $headers);
                }
                return response()->file($res['path'], $headers);
            }
        }

        abort(404, 'No se pudo cargar el archivo PDF del muestreo.');
    }

    /**
     * Resuelve una ruta física local o UNC (\\172.40.5.84\...) sin congelar Windows cuando la VPN está apagada.
     */
    private function resolverRutaDirectaServidor(?string $rutaOrigen): ?string
    {
        $ruta = trim((string) $rutaOrigen);
        if ($ruta === '' || str_starts_with($ruta, 'stellum:')) {
            return null;
        }
        if (preg_match('/^\\\\\\\\([^\\\\]+)\\\\/', $ruta, $m)) {
            $host = $m[1];
            $key = 'smb_host_reachable_' . md5($host);
            $alcanzable = Cache::remember($key, 60, function () use ($host) {
                $fp = @fsockopen($host, 445, $errno, $errstr, 0.15);
                if ($fp) {
                    @fclose($fp);
                    return true;
                }
                return false;
            });
            if (!$alcanzable) {
                return null;
            }
        }
        return (@is_file($ruta) && @filesize($ruta) > 100) ? $ruta : null;
    }

    /**
     * Devuelve el progreso en tiempo real del muestreo actual para sincronizar a varios validadores en sesión.
     */
    public function progresoValidador(int $controlId)
    {
        $usuario = Auth::user();
        abort_unless(
            $usuario && $usuario->hasAnyRole(['Validador - IREC', 'Calidad', 'superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']),
            403
        );

        $ctrl = ControlMuestreo::find($controlId);
        if (!$ctrl) {
            return response()->json(['ok' => false]);
        }

        $validadoresActivos = ArchivoMuestreo::where('control_muestreo_id', $ctrl->id)
            ->where('estado', 'en_captura')
            ->distinct('calidad_user_id')
            ->count('calidad_user_id');

        return response()->json([
            'ok'       => true,
            'muestreo' => [
                'id'                  => $ctrl->id,
                'folio'               => $ctrl->folio,
                'fecha_laboral'       => $ctrl->fecha_laboral,
                'turno'               => $ctrl->turno,
                'muestra'             => (int) $ctrl->muestra,
                'revisados'           => (int) $ctrl->revisados,
                'errores_detectados'  => (int) $ctrl->errores_detectados,
                'errores_permitidos'  => (int) $ctrl->errores_permitidos,
                'estado'              => $ctrl->estado,
                'finalizado'          => in_array($ctrl->estado, ['aprobado', 'rechazado'], true),
                'validadores_activos' => $validadoresActivos,
            ],
        ]);
    }

    /**
     * Obtiene en memoria los indice_pdf_id y hashes de PDFs marcados para rotación
     * (tanto en solicitudes_rotacion como en auditoria_sellos) para excluirlos del muestreo.
     */
    private function obtenerMarcadosParaRotar(): array
    {
        $ids = [];
        $hashes = [];

        if (\Illuminate\Support\Facades\Schema::hasTable('solicitudes_rotacion')) {
            $sols = DB::table('solicitudes_rotacion')
                ->where('estado', '!=', 'rechazada')
                ->get(['indice_pdf_id', 'hash_anterior', 'hash_nuevo']);
            foreach ($sols as $s) {
                if (!empty($s->indice_pdf_id)) {
                    $ids[(int) $s->indice_pdf_id] = true;
                }
                foreach (['hash_anterior', 'hash_nuevo'] as $col) {
                    $h = strtolower(trim((string) ($s->$col ?? '')));
                    if ($h !== '') {
                        $hashes[$h] = true;
                    }
                }
            }
        }

        $audRot = DB::table('auditoria_sellos')
            ->where(function ($q) {
                $q->whereRaw("LOWER(COALESCE(accion, '')) LIKE '%rotar%'")
                  ->orWhereRaw("LOWER(COALESCE(detalles, '')) LIKE '%rotad%'")
                  ->orWhereRaw("LOWER(COALESCE(detalles, '')) LIKE '%rotac%'");
            })
            ->get(['indice_pdf_id', 'hash']);
        foreach ($audRot as $ar) {
            if (!empty($ar->indice_pdf_id)) {
                $ids[(int) $ar->indice_pdf_id] = true;
            }
            $h = strtolower(trim((string) ($ar->hash ?? '')));
            if ($h !== '') {
                $hashes[$h] = true;
            }
        }

        return ['ids' => $ids, 'hashes' => $hashes];
    }

    /**
     * Determina si un registro candidato de auditoria_sellos está marcado para rotación.
     */
    private function esRegistroMarcadoParaRotar(object $row, array $marcadosRotar): bool
    {
        $idPdf = !empty($row->indice_pdf_id) ? (int) $row->indice_pdf_id : 0;
        if ($idPdf > 0 && isset($marcadosRotar['ids'][$idPdf])) {
            return true;
        }
        $h = strtolower(trim((string) ($row->hash ?? '')));
        if ($h !== '' && isset($marcadosRotar['hashes'][$h])) {
            return true;
        }
        $det = strtolower((string) ($row->detalles ?? ''));
        if ($det !== '' && (str_contains($det, 'rotad') || str_contains($det, 'rotac'))) {
            return true;
        }
        return false;
    }

    /**
     * Descarga el reporte Excel de un lote de muestreo específico usando la plantilla oficial.
     */
    public function exportarExcelLote(int $id)
    {
        $control = ControlMuestreo::findOrFail($id);
        $restTurno = $this->obtenerRestriccionTurnoUsuario();
        if ($restTurno['restringir'] && strcasecmp(self::normalizarTurno((string) $control->turno), $restTurno['turno']) !== 0) {
            abort(403, 'Este lote de muestreo pertenece a otro turno.');
        }
        $nombreHoja = $this->obtenerNombreHojaMuestreo($control);
        return $this->generarRespuestaExcelMuestreos(collect([$control]), "Validacion_{$nombreHoja}.xlsx");
    }

    /**
     * Descarga un solo archivo Excel con una hoja por cada lote de muestreo generado (VAL-M-001, VAL-V-001, ...).
     */
    public function exportarExcelTodos()
    {
        $restTurno = $this->obtenerRestriccionTurnoUsuario();
        $query = ControlMuestreo::orderBy('fecha_laboral', 'asc')
            ->orderBy('id', 'asc');
        if ($restTurno['restringir']) {
            $query->whereRaw('LOWER(turno) = ?', [strtolower($restTurno['turno'])]);
        }
        $controles = $query->get();

        if ($controles->isEmpty()) {
            return back()->with('error', 'No hay lotes de muestreo generados para exportar.');
        }

        $nombreArchivo = 'Validacion_Muestreos_Todos_' . date('Y-m-d') . '.xlsx';
        return $this->generarRespuestaExcelMuestreos($controles, $nombreArchivo);
    }

    /**
     * Convierte el folio IREC-M-001 / IREC-V-001 al nombre de hoja VAL-M-001 / VAL-V-001.
     */
    private function obtenerNombreHojaMuestreo(ControlMuestreo $control): string
    {
        $folio = $control->folio;
        $hoja = preg_replace('/^IREC-/i', 'VAL-', $folio);
        return substr(preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '-', (string) $hoja), 0, 31);
    }

    /**
     * Construye y descarga el archivo Excel clonando la plantilla resources/plantillas/excel_muestreo.xlsx.
     */
    private function generarRespuestaExcelMuestreos($controles, string $nombreArchivo)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $rutaPlantilla = resource_path('plantillas/excel_muestreo.xlsx');
        if (!is_file($rutaPlantilla)) {
            $rutaPlantilla = storage_path('app/plantillas/excel_muestreo.xlsx');
        }
        if (!is_file($rutaPlantilla)) {
            abort(500, 'No se encontró la plantilla excel_muestreo.xlsx en resources/plantillas/ ni en storage/app/plantillas/.');
        }

        $spreadsheet = IOFactory::load($rutaPlantilla);
        $hojaPlantillaVirgen = clone $spreadsheet->getSheet(0);
        $spreadsheet->getSheet(0)->setTitle('__PLANTILLA_TMP__');
        $hojasUsadas = [];

        foreach ($controles->values() as $control) {
            // Nombre de hoja único: VAL-M-001, VAL-V-001, ...
            $tituloBase = $this->obtenerNombreHojaMuestreo($control);
            $tituloFinal = $tituloBase;
            $suf = 2;
            while (isset($hojasUsadas[$tituloFinal])) {
                $tituloFinal = substr($tituloBase, 0, 28) . '_' . $suf;
                $suf++;
            }
            $hojasUsadas[$tituloFinal] = true;

            // Clonar siempre desde la plantilla virgen y renombrar ANTES de agregar al libro
            $sheet = clone $hojaPlantillaVirgen;
            $sheet->setTitle($tituloFinal);
            $spreadsheet->addSheet($sheet);

            $archivos = ArchivoMuestreo::with('revisorCalidad:id,name,user')
                ->where('control_muestreo_id', $control->id)
                ->orderBy('id', 'asc')
                ->get();

            $totalFilas = $archivos->count();
            $filaInicio = 7;
            $filasPlantilla = 18; // Filas 7..24 en la plantilla; fila 25 es TOTAL

            if ($totalFilas > $filasPlantilla) {
                $sheet->insertNewRowBefore(25, $totalFilas - $filasPlantilla);
            } elseif ($totalFilas < $filasPlantilla) {
                $filasConservar = max(1, $totalFilas);
                $borrarDesde = $filaInicio + $filasConservar;
                $cantidadBorrar = $filasPlantilla - $filasConservar;
                if ($cantidadBorrar > 0) {
                    $sheet->removeRow($borrarDesde, $cantidadBorrar);
                }
            }

            $fechaValidacionFmt = \Carbon\Carbon::parse($control->fecha_laboral)->format('d/m/Y');
            $ultimaFilaDatos = $filaInicio + max(1, $totalFilas) - 1;
            $filaTotal = $ultimaFilaDatos + 1;

            // Clonar estilo base de la fila 7 a todas las filas de datos
            if ($ultimaFilaDatos > $filaInicio) {
                foreach (['B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'] as $col) {
                    $sheet->duplicateStyle(
                        $sheet->getStyle("{$col}{$filaInicio}"),
                        "{$col}" . ($filaInicio + 1) . ":{$col}{$ultimaFilaDatos}"
                    );
                }
            }

            foreach ($archivos as $i => $a) {
                $r = $filaInicio + $i;
                $detalles = (string) ($a->detalles ?? '');
                $completado = ($a->estado === 'completado');

                // Mal indexado: ✅ (bien indexado) o ❌ (mal indexado)
                if (!$completado) {
                    $malIndexado = 'Pendiente';
                } elseif (
                    str_contains($detalles, 'Indexación: ❌')
                    || $a->accion_muestreo === 'renombrado'
                    || ($a->es_correcto === false && !str_contains($detalles, 'Indexación: ✅'))
                ) {
                    $malIndexado = '❌';
                } else {
                    $malIndexado = '✅';
                }

                // Imágenes observadas: marcar si tiene al menos un criterio de calidad observado/con error
                if (!$completado) {
                    $imgObservadas = 'Pendiente';
                } elseif (preg_match('/Imágenes:\s*(❌|📝)\s*(.+)$/u', $detalles, $mImg)) {
                    $imgObservadas = $mImg[1] . ' ' . trim($mImg[2]);
                } elseif (str_contains($detalles, 'Imágenes: ❌') || str_contains($detalles, 'Imágenes: 📝')) {
                    $imgObservadas = '❌';
                } else {
                    $imgObservadas = '✅';
                }

                $sheet->setCellValue("B{$r}", $i + 1);
                $sheet->setCellValue("C{$r}", $a->revisorCalidad?->name ?? 'Sin asignar');
                $sheet->setCellValue("D{$r}", $a->revisorCalidad?->user ?? '');
                $sheet->setCellValue("E{$r}", $a->archivo_capturado ?: ($a->archivo_original ?: ''));
                $sheet->setCellValue("F{$r}", (int) ($a->paginas ?: 1));
                $sheet->setCellValue("G{$r}", $malIndexado);
                $sheet->setCellValue("H{$r}", $imgObservadas);
                $sheet->setCellValue("I{$r}", $control->turno);
                $sheet->setCellValue("J{$r}", $fechaValidacionFmt);
            }

            // Actualizar fórmula de TOTAL en la fila final
            $sheet->setCellValue("B{$filaTotal}", 'TOTAL');
            $sheet->setCellValue("F{$filaTotal}", "=SUM(F{$filaInicio}:F{$ultimaFilaDatos})");
            $sheet->setCellValue("G{$filaTotal}", "=COUNTIF(G{$filaInicio}:G{$ultimaFilaDatos},\"❌\")");
            $sheet->setCellValue("H{$filaTotal}", "=COUNTIF(H{$filaInicio}:H{$ultimaFilaDatos},\"❌*\")+COUNTIF(H{$filaInicio}:H{$ultimaFilaDatos},\"📝*\")");
        }

        // Eliminar la hoja temporal de la plantilla original y activar la primera hoja generada
        $spreadsheet->removeSheetByIndex(0);
        $spreadsheet->setActiveSheetIndex(0);

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $nombreArchivo, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control'       => 'max-age=0',
        ]);
    }
}
