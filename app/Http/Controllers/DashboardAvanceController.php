<?php

namespace App\Http\Controllers;

use App\Models\ArchivoSesion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardAvanceController extends Controller
{
    public function index()
    {
        $usuario = Auth::user();
        abort_unless($usuario && $usuario->hasAnyRole(['superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS', 'Estadísticas']), 403, 'Acceso exclusivo para Administradores, Supervisores y Estadísticas.');

        return view('dashboard.avance_global', $this->construirDatos());
    }

    public function datos()
    {
        $usuario = Auth::user();
        abort_unless($usuario && $usuario->hasAnyRole(['superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS', 'Estadísticas']), 403);

        return response()->json([
            'ok' => true,
            'actualizado_en' => now()->format('H:i:s'),
            'datos' => $this->construirDatos(),
        ]);
    }

    private function construirDatos(): array
    {

        $metaEntregables = (int) config('metas_entregables.total_entregables', 1120130);
        $metaPaginas     = (int) config('metas_entregables.total_paginas', 22079039);
        $totalIndice     = (int) config('metas_entregables.total_indice', 1671607);
        $totalEliminados = (int) config('metas_entregables.total_eliminados', 551477);
        $metasDel        = config('metas_entregables.por_delegacion', []);

        // Resumen global desde auditoria_sellos (dividiendo inconsistencias por tipo en catalogo_inconsistencias)
        $resumen = DB::table('auditoria_sellos as a')
            ->leftJoin('catalogo_inconsistencias as ci', 'ci.codigo', '=', 'a.inconsistencia_codigo')
            ->selectRaw("
                COUNT(*) as total_trabajados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) IN ('renombrado', 'renombrar') THEN 1 ELSE 0 END) as renombrados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) IN ('validado', 'validar') THEN 1 ELSE 0 END) as validados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' THEN 1 ELSE 0 END) as inconsistencias,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' AND COALESCE(ci.tipo, 'imagenes') != 'indexacion' THEN 1 ELSE 0 END) as inconsistencias_imagenes,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' AND ci.tipo = 'indexacion' THEN 1 ELSE 0 END) as inconsistencias_criterios,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%eliminad%' OR LOWER(COALESCE(a.accion, '')) LIKE '%eliminar%' THEN 1 ELSE 0 END) as eliminados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%no_considerado%' OR LOWER(COALESCE(a.accion, '')) LIKE '%no considerado%' THEN 1 ELSE 0 END) as no_considerados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%mover_libro%' OR LOWER(COALESCE(a.accion, '')) LIKE '%mover a libro%' THEN 1 ELSE 0 END) as mover_libros,
                SUM(CASE WHEN a.estado_aplicacion = 'aplicado' THEN 1 ELSE 0 END) as aplicados_stellum,
                SUM(COALESCE(a.paginas, 0)) as paginas_trabajadas,
                AVG(NULLIF(a.tiempo_captura, 0)) as promedio_segundos
            ")
            ->first();

        $totalTrabajados         = (int) ($resumen->total_trabajados ?? 0);
        $renombrados             = (int) ($resumen->renombrados ?? 0);
        $validados               = (int) ($resumen->validados ?? 0);
        $inconsistencias         = (int) ($resumen->inconsistencias ?? 0);
        $inconsistenciasImagenes = (int) ($resumen->inconsistencias_imagenes ?? 0);
        $inconsistenciasCriterios = (int) ($resumen->inconsistencias_criterios ?? 0);
        $eliminados              = (int) ($resumen->eliminados ?? 0);
        $noConsiderados          = (int) ($resumen->no_considerados ?? 0);
        $moverLibros             = (int) ($resumen->mover_libros ?? 0);
        $aplicadosStellum        = (int) ($resumen->aplicados_stellum ?? 0);
        $paginasTrabajadas       = (int) ($resumen->paginas_trabajadas ?? 0);
        $promedioSegundos        = $resumen->promedio_segundos ? round((float) $resumen->promedio_segundos, 1) : 0;

        $faltantes         = max(0, $metaEntregables - $totalTrabajados);
        $porcentajeAvance  = $metaEntregables > 0 ? round(($totalTrabajados / $metaEntregables) * 100, 3) : 0;
        $porcentajePaginas = $metaPaginas > 0 ? round(($paginasTrabajadas / $metaPaginas) * 100, 3) : 0;

        // Hoy y en captura activa
        $hoyTotal = (int) DB::table('auditoria_sellos')
            ->whereDate('fecha_hora', now()->toDateString())
            ->count();

        $enCapturaActiva = (int) ArchivoSesion::where('estado', 'en_captura')
            ->where(function ($q) {
                $q->whereNull('expira_en')->orWhere('expira_en', '>=', now());
            })
            ->count();

        // Avance por delegación (cruzando nombres normalizados sin acentos)
        $trabajadosPorDel = DB::table('auditoria_sellos as a')
            ->leftJoin('delegaciones as d', 'd.id', '=', 'a.delegacion_id')
            ->leftJoin('catalogo_inconsistencias as ci', 'ci.codigo', '=', 'a.inconsistencia_codigo')
            ->selectRaw("
                COALESCE(d.nombre, a.directorio, 'SIN DELEGACION') as del_nombre,
                COUNT(*) as total,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) IN ('renombrado', 'renombrar') THEN 1 ELSE 0 END) as renombrados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) IN ('validado', 'validar') THEN 1 ELSE 0 END) as validados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' THEN 1 ELSE 0 END) as inconsistencias,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' AND COALESCE(ci.tipo, 'imagenes') != 'indexacion' THEN 1 ELSE 0 END) as inconsistencias_imagenes,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' AND ci.tipo = 'indexacion' THEN 1 ELSE 0 END) as inconsistencias_criterios,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%eliminad%' OR LOWER(COALESCE(a.accion, '')) LIKE '%eliminar%' THEN 1 ELSE 0 END) as eliminados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%no_considerado%' OR LOWER(COALESCE(a.accion, '')) LIKE '%no considerado%' THEN 1 ELSE 0 END) as no_considerados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%mover_libro%' OR LOWER(COALESCE(a.accion, '')) LIKE '%mover a libro%' THEN 1 ELSE 0 END) as mover_libros,
                SUM(COALESCE(a.paginas, 0)) as paginas
            ")
            ->groupBy('del_nombre')
            ->get();

        $mapaDel = [];
        foreach ($trabajadosPorDel as $row) {
            $clave = self::normalizarNombre((string) $row->del_nombre);
            if (!isset($mapaDel[$clave])) {
                $mapaDel[$clave] = ['total' => 0, 'renombrados' => 0, 'validados' => 0, 'inconsistencias' => 0, 'inconsistencias_imagenes' => 0, 'inconsistencias_criterios' => 0, 'mover_libros' => 0, 'eliminados' => 0, 'no_considerados' => 0, 'paginas' => 0];
            }
            $mapaDel[$clave]['total']                    += (int) $row->total;
            $mapaDel[$clave]['renombrados']              += (int) $row->renombrados;
            $mapaDel[$clave]['validados']                += (int) $row->validados;
            $mapaDel[$clave]['inconsistencias']          += (int) $row->inconsistencias;
            $mapaDel[$clave]['inconsistencias_imagenes'] += (int) $row->inconsistencias_imagenes;
            $mapaDel[$clave]['inconsistencias_criterios'] += (int) $row->inconsistencias_criterios;
            $mapaDel[$clave]['mover_libros']             += (int) $row->mover_libros;
            $mapaDel[$clave]['eliminados']               += (int) $row->eliminados;
            $mapaDel[$clave]['no_considerados']          += (int) $row->no_considerados;
            $mapaDel[$clave]['paginas']                  += (int) $row->paginas;
        }

        $delegacionesAvance = [];
        foreach ($metasDel as $m) {
            $clave = self::normalizarNombre($m['nombre']);
            $est = $mapaDel[$clave] ?? ['total' => 0, 'renombrados' => 0, 'validados' => 0, 'inconsistencias' => 0, 'inconsistencias_imagenes' => 0, 'inconsistencias_criterios' => 0, 'mover_libros' => 0, 'eliminados' => 0, 'no_considerados' => 0, 'paginas' => 0];
            $meta = (int) $m['meta'];
            $trab = $est['total'];
            $falt = max(0, $meta - $trab);
            $pct  = $meta > 0 ? round(($trab / $meta) * 100, 2) : 0;

            $delegacionesAvance[] = [
                'nombre'                    => $m['nombre'],
                'meta'                      => $meta,
                'paginas_meta'              => (int) $m['paginas'],
                'trabajados'                => $trab,
                'renombrados'               => $est['renombrados'],
                'validados'                 => $est['validados'],
                'inconsistencias'           => $est['inconsistencias'],
                'inconsistencias_imagenes'  => $est['inconsistencias_imagenes'],
                'inconsistencias_criterios' => $est['inconsistencias_criterios'],
                'mover_libros'              => $est['mover_libros'],
                'eliminados'                => $est['eliminados'],
                'no_considerados'           => $est['no_considerados'],
                'paginas_avance'            => $est['paginas'],
                'faltantes'                 => $falt,
                'porcentaje'                => $pct,
            ];
        }

        // Tendencia últimos 14 días
        $desde14 = now()->subDays(13)->startOfDay();
        $porDiaRaw = DB::table('auditoria_sellos as a')
            ->leftJoin('catalogo_inconsistencias as ci', 'ci.codigo', '=', 'a.inconsistencia_codigo')
            ->where('a.fecha_hora', '>=', $desde14)
            ->selectRaw("
                DATE(a.fecha_hora) as dia,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) IN ('renombrado', 'renombrar') THEN 1 ELSE 0 END) as renombrados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) IN ('validado', 'validar') THEN 1 ELSE 0 END) as validados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' THEN 1 ELSE 0 END) as inconsistencias,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' AND COALESCE(ci.tipo, 'imagenes') != 'indexacion' THEN 1 ELSE 0 END) as inconsistencias_imagenes,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%inconsistencia%' AND ci.tipo = 'indexacion' THEN 1 ELSE 0 END) as inconsistencias_criterios,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%mover_libro%' OR LOWER(COALESCE(a.accion, '')) LIKE '%mover a libro%' THEN 1 ELSE 0 END) as mover_libros,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%eliminad%' OR LOWER(COALESCE(a.accion, '')) LIKE '%eliminar%' THEN 1 ELSE 0 END) as eliminados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) LIKE '%no_considerado%' OR LOWER(COALESCE(a.accion, '')) LIKE '%no considerado%' THEN 1 ELSE 0 END) as no_considerados
            ")
            ->groupBy('dia')
            ->orderBy('dia')
            ->get()
            ->keyBy('dia');

        $tendenciaDias = [];
        for ($i = 13; $i >= 0; $i--) {
            $fecha = now()->subDays($i)->format('Y-m-d');
            $r = $porDiaRaw->get($fecha);
            $tendenciaDias[] = [
                'dia'                       => now()->subDays($i)->format('d/m'),
                'renombrados'               => (int) ($r->renombrados ?? 0),
                'validados'                 => (int) ($r->validados ?? 0),
                'inconsistencias'           => (int) ($r->inconsistencias ?? 0),
                'inconsistencias_imagenes'  => (int) ($r->inconsistencias_imagenes ?? 0),
                'inconsistencias_criterios' => (int) ($r->inconsistencias_criterios ?? 0),
                'mover_libros'              => (int) ($r->mover_libros ?? 0),
                'eliminados'                => (int) ($r->eliminados ?? 0),
                'no_considerados'           => (int) ($r->no_considerados ?? 0),
            ];
        }

        // Top capturistas (Global, Hoy, Hoy Matutino, Hoy Vespertino)
        $hoyFecha = now()->toDateString();
        $topCapturistas = $this->consultarTopCapturistas();
        $topCapturistasFiltros = [
            'global'     => $topCapturistas,
            'hoy'        => $this->consultarTopCapturistas($hoyFecha),
            'matutino'   => $this->consultarTopCapturistas($hoyFecha, 'matutino'),
            'vespertino' => $this->consultarTopCapturistas($hoyFecha, 'vespertino'),
        ];

        return compact(
            'metaEntregables',
            'metaPaginas',
            'totalIndice',
            'totalEliminados',
            'totalTrabajados',
            'renombrados',
            'validados',
            'inconsistencias',
            'inconsistenciasImagenes',
            'inconsistenciasCriterios',
            'eliminados',
            'noConsiderados',
            'moverLibros',
            'aplicadosStellum',
            'paginasTrabajadas',
            'promedioSegundos',
            'faltantes',
            'porcentajeAvance',
            'porcentajePaginas',
            'hoyTotal',
            'enCapturaActiva',
            'delegacionesAvance',
            'tendenciaDias',
            'topCapturistas',
            'topCapturistasFiltros'
        );
    }

    private function consultarTopCapturistas(?string $fecha = null, ?string $turnoNombre = null)
    {
        $query = DB::table('auditoria_sellos as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('turnos as t', 't.id', '=', 'u.turno_id')
            ->selectRaw("
                COALESCE(u.name, 'Sin Usuario') as nombre,
                COUNT(*) as total,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) IN ('renombrado', 'renombrar') THEN 1 ELSE 0 END) as renombrados,
                SUM(CASE WHEN LOWER(COALESCE(a.accion, '')) IN ('validado', 'validar') THEN 1 ELSE 0 END) as validados,
                SUM(COALESCE(a.paginas, 0)) as paginas,
                ROUND(AVG(NULLIF(a.tiempo_captura, 0)), 1) as prom_seg
            ");

        if ($fecha !== null) {
            $query->whereDate('a.fecha_hora', $fecha);
        }

        if ($turnoNombre !== null) {
            $query->whereRaw("LOWER(TRIM(COALESCE(t.nombre, u.turno, ''))) = ?", [strtolower(trim($turnoNombre))]);
        }

        return $query
            ->groupBy('a.user_id', 'u.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get();
    }

    private static function normalizarNombre(string $texto): string
    {
        $t = mb_strtoupper(trim($texto), 'UTF-8');
        $mapa = ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N'];
        return strtr($t, $mapa);
    }
}
