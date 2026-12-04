<?php

namespace App\Http\Controllers;

use App\Models\Asistencia;
use App\Models\Turno;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AsistenciaReporteController extends Controller
{
    /**
     * Colores de fila por turno idénticos a services/excel_report_service.py (chequeo_biometrico).
     */
    private const SHIFT_FILL_COLORS = [
        'MATUTINO'   => 'E2EFDA',
        'VESPERTINO' => 'FFF2CC',
        'NOCTURNO'   => 'D9E1F2',
    ];

    private const DEFAULT_ROW_FILL_COLOR = 'F2F2F2';

    private const SHIFT_SORT_ORDER = [
        'MATUTINO'   => 1,
        'VESPERTINO' => 2,
        'NOCTURNO'   => 3,
    ];

    /**
     * Vista de Consulta de Asistencias, KPIs y Exportación Excel (.xlsx) / CSV Detallado en Administración.
     */
    public function index(Request $request)
    {
        $datos = $this->consultarRegistros($request);

        return view('configuracion.asistencias_reportes', $datos);
    }

    /**
     * Exporta el archivo .xlsx en formato matriz por día con subcolumnas RE y RS,
     * idéntico a export_simple_attendance_xlsx() del proyecto chequeo_biometrico.
     */
    public function exportarExcel(Request $request)
    {
        $datos = $this->consultarRegistros($request);
        $registros = $datos['registros'];
        $fechaInicio = $datos['fechaInicio'];
        $fechaFin = $datos['fechaFin'];

        if (empty($registros)) {
            return redirect()->back()->with('error', 'No hay registros de asistencia para los filtros seleccionados.');
        }

        // 1. Reunir días únicos ordenados cronológicamente (YYYY-MM-DD) y agrupar personas por (user_id, turno)
        $fechasSet = [];
        $personas = [];

        foreach ($registros as $reg) {
            $fechaRaw = substr(trim((string) ($reg['fecha_laboral'] ?? '')), 0, 10);
            if ($fechaRaw === '') {
                $entradaRaw = trim((string) ($reg['hora_entrada'] ?? ''));
                $fechaRaw = strlen($entradaRaw) >= 10 ? substr($entradaRaw, 0, 10) : '';
            }
            if ($fechaRaw !== '') {
                $fechasSet[$fechaRaw] = true;
            }

            $nombre = trim((string) ($reg['user_name'] ?? ''));
            $turno = mb_strtoupper(trim((string) ($reg['turno_nombre'] ?? 'SIN TURNO')), 'UTF-8');
            if ($turno === '') {
                $turno = 'SIN TURNO';
            }
            $uid = array_key_exists('user_id', $reg) && $reg['user_id'] !== null
                ? (string) $reg['user_id']
                : mb_strtolower($nombre, 'UTF-8');
            $key = $uid . '|' . $turno;

            if (!isset($personas[$key])) {
                $personas[$key] = [
                    'nombre' => $nombre,
                    'turno'  => $turno,
                    'dias'   => [],
                ];
            }

            if ($fechaRaw !== '') {
                $personas[$key]['dias'][$fechaRaw] = [
                    $this->extraerHora($reg['hora_entrada'] ?? null),
                    $this->extraerHora($reg['hora_primer_registro'] ?? null),
                    $this->extraerHora($reg['hora_salida'] ?? null),
                ];
            }
        }

        $fechasOrdenadas = array_keys($fechasSet);
        sort($fechasOrdenadas);
        if (empty($fechasOrdenadas) && $fechaInicio !== '') {
            $fechasOrdenadas = [substr($fechaInicio, 0, 10)];
        }

        $personasOrdenadas = array_values($personas);
        usort($personasOrdenadas, function (array $a, array $b): int {
            $rankA = $this->pesoTurno($a['turno']);
            $rankB = $this->pesoTurno($b['turno']);
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }
            $cmpTurno = strcmp($a['turno'], $b['turno']);
            if ($cmpTurno !== 0) {
                return $cmpTurno;
            }
            return strcmp(mb_strtolower($a['nombre'], 'UTF-8'), mb_strtolower($b['nombre'], 'UTF-8'));
        });

        // 2. Construir libro y hoja con el estilo exacto de chequeo_biometrico
        $spreadsheet = new Spreadsheet();
        $ws = $spreadsheet->getActiveSheet();
        $ws->setTitle('Asistencia por Fecha');
        $ws->setShowGridlines(true);

        $styleHeaderMain = [
            'font' => ['name' => 'Calibri', 'size' => 11, 'bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F497D']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'FFFFFF'],
                ],
            ],
        ];

        $styleHeaderSub = [
            'font' => ['name' => 'Calibri', 'size' => 10, 'bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2F5597']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'FFFFFF'],
                ],
            ],
        ];

        $ws->getRowDimension(1)->setRowHeight(24);
        $ws->getRowDimension(2)->setRowHeight(20);

        // Columnas fijas A (NOMBRE) y B (TURNO) combinadas verticalmente A1:A2 y B1:B2
        $ws->mergeCells('A1:A2');
        $ws->mergeCells('B1:B2');
        $ws->setCellValue('A1', 'NOMBRE');
        $ws->setCellValue('B1', 'TURNO');
        $ws->getStyle('A1:B2')->applyFromArray($styleHeaderMain);

        // Columnas por día: cada día ocupa 3 columnas (RE, 1er Reg. y RS)
        $colCursor = 3;
        foreach ($fechasOrdenadas as $isoDate) {
            $colRe = Coordinate::stringFromColumnIndex($colCursor);
            $colPr = Coordinate::stringFromColumnIndex($colCursor + 1);
            $colRs = Coordinate::stringFromColumnIndex($colCursor + 2);

            $ws->mergeCells("{$colRe}1:{$colRs}1");
            $ws->setCellValue("{$colRe}1", $this->formatearFechaCabecera($isoDate));
            $ws->getStyle("{$colRe}1:{$colRs}1")->applyFromArray($styleHeaderMain);

            $ws->setCellValue("{$colRe}2", 'RE');
            $ws->setCellValue("{$colPr}2", '1er Reg.');
            $ws->setCellValue("{$colRs}2", 'RS');
            $ws->getStyle("{$colRe}2:{$colRs}2")->applyFromArray($styleHeaderSub);

            $ws->getColumnDimension($colRe)->setWidth(11.5);
            $ws->getColumnDimension($colPr)->setWidth(11.5);
            $ws->getColumnDimension($colRs)->setWidth(11.5);
            $colCursor += 3;
        }

        $maxColLetra = Coordinate::stringFromColumnIndex(max(2, $colCursor - 1));

        // 3. Pintar filas de personas (una fila por persona)
        $maxNombreLen = 28;
        $maxTurnoLen = 13;

        foreach ($personasOrdenadas as $idx => $persona) {
            $rowNum = 3 + $idx;
            $ws->getRowDimension($rowNum)->setRowHeight(20);
            $rowColor = $this->colorTurno($persona['turno']);

            $nombreVal = $persona['nombre'];
            $turnoVal = $persona['turno'];
            $maxNombreLen = max($maxNombreLen, mb_strlen($nombreVal, 'UTF-8'));
            $maxTurnoLen = max($maxTurnoLen, mb_strlen($turnoVal, 'UTF-8'));

            $ws->setCellValue("A{$rowNum}", $nombreVal);
            $ws->setCellValue("B{$rowNum}", $turnoVal);

            $colCursor = 3;
            foreach ($fechasOrdenadas as $isoDate) {
                [$reVal, $prVal, $rsVal] = $persona['dias'][$isoDate] ?? ['', '', ''];
                $colRe = Coordinate::stringFromColumnIndex($colCursor);
                $colPr = Coordinate::stringFromColumnIndex($colCursor + 1);
                $colRs = Coordinate::stringFromColumnIndex($colCursor + 2);

                $ws->setCellValue("{$colRe}{$rowNum}", $reVal !== '' ? $reVal : null);
                $ws->setCellValue("{$colPr}{$rowNum}", $prVal !== '' ? $prVal : null);
                $ws->setCellValue("{$colRs}{$rowNum}", $rsVal !== '' ? $rsVal : null);

                $colCursor += 3;
            }

            $ws->getStyle("A{$rowNum}:{$maxColLetra}{$rowNum}")->applyFromArray([
                'font' => ['name' => 'Calibri', 'size' => 11, 'bold' => false, 'color' => ['rgb' => '000000']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowColor]],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color'       => ['rgb' => 'BFBFBF'],
                    ],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical'   => Alignment::VERTICAL_CENTER,
                ],
            ]);
            $ws->getStyle("A{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        }

        $ws->getColumnDimension('A')->setWidth(min($maxNombreLen + 6, 48));
        $ws->getColumnDimension('B')->setWidth(min($maxTurnoLen + 5, 22));

        // Inmovilizar NOMBRE, TURNO y las 2 filas de encabezado (C3)
        $ws->freezePane('C3');

        // Configurar hoja horizontal ajustada a 1 página de ancho para impresión
        $ws->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $ws->getPageSetup()->setFitToWidth(1);
        $ws->getPageSetup()->setFitToHeight(0);
        $ws->getSheetView()->setView(\PhpOffice\PhpSpreadsheet\Worksheet\SheetView::SHEETVIEW_NORMAL);
        $ws->getPageSetup()->setFitToPage(true);

        $fileName = "Resumen_Asistencia_Por_Fecha_{$fechaInicio}_a_{$fechaFin}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Exporta el CSV detallado (UTF-8 con BOM) idéntico a _export_csv() de chequeo_biometrico.
     */
    public function exportarCsv(Request $request)
    {
        $datos = $this->consultarRegistros($request);
        $registros = $datos['registros'];
        $fechaInicio = $datos['fechaInicio'];
        $fechaFin = $datos['fechaFin'];

        if (empty($registros)) {
            return redirect()->back()->with('error', 'No hay registros de asistencia para los filtros seleccionados.');
        }

        $headers = [
            'Fecha Laboral',
            'Usuario',
            'Login',
            'Turno',
            'Entrada Esperada',
            'Hora Entrada',
            'Hora 1er Registro',
            'Hora Salida',
            'Retardo (min)',
            'Tiempo Laborado',
            'Estatus',
            'Dedo',
            'Dispositivo Entrada',
            'Dispositivo Salida',
        ];

        $fileName = "asistencia_{$fechaInicio}_a_{$fechaFin}.csv";

        return response()->streamDownload(function () use ($headers, $registros) {
            $out = fopen('php://output', 'w');
            // UTF-8 con BOM para que Excel abra acentos correctamente en Windows
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($registros as $r) {
                fputcsv($out, [
                    $r['fecha_laboral'] ?? '',
                    $r['user_name'] ?? '',
                    $r['user_login'] ?? '',
                    $r['turno_nombre'] ?? '',
                    $r['hora_entrada_esperada'] ?? '',
                    $r['hora_entrada'] ?? '',
                    $r['hora_primer_registro'] ?? '',
                    !empty($r['hora_salida']) ? $r['hora_salida'] : 'Pendiente',
                    $r['minutos_retardo'] ?? 0,
                    $r['horas_trabajadas'] ?? '',
                    $r['estatus_etiqueta'] ?? '',
                    $r['dedo'] ?? '',
                    $r['dispositivo_entrada'] ?? '',
                    $r['dispositivo_salida'] ?? '',
                ]);
            }
            fclose($out);
        }, $fileName, [
            'Content-Type'  => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Consulta filtrada de asistencias + KPIs, idéntica a BiometricoApiController::historialAsistencia().
     */
    private function consultarRegistros(Request $request): array
    {
        $tz = config('app.timezone', 'America/Mexico_City');
        $hoy = now()->timezone($tz)->toDateString();

        $fechaInicio = trim((string) $request->input('fecha_inicio', $hoy));
        $fechaFin = trim((string) $request->input('fecha_fin', $hoy));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio)) {
            $fechaInicio = $hoy;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin)) {
            $fechaFin = $hoy;
        }
        if ($fechaInicio > $fechaFin) {
            [$fechaInicio, $fechaFin] = [$fechaFin, $fechaInicio];
        }

        $turnoId = $request->input('turno_id');
        $turnoId = ($turnoId !== null && $turnoId !== '') ? (int) $turnoId : null;
        $estatus = trim((string) $request->input('estatus', ''));

        $query = Asistencia::with(['usuario.turnoRelacion', 'turno', 'huella']);
        $query->whereDate('fecha_laboral', '>=', $fechaInicio)
            ->whereDate('fecha_laboral', '<=', $fechaFin);

        if ($turnoId) {
            $query->whereHas('usuario', fn ($qu) => $qu->where('turno_id', $turnoId));
        }
        if ($estatus !== '') {
            $query->where('estatus', $estatus);
        }

        $items = $query
            ->orderByDesc('fecha_laboral')
            ->orderByDesc('hora_entrada')
            ->limit(5000)
            ->get();

        $kpis = [
            'total'     => $items->count(),
            'a_tiempo'  => $items->where('estatus', 'a_tiempo')->count(),
            'retardos'  => $items->where('estatus', 'retardo')->count(),
            'en_turno'  => $items->whereNull('hora_salida')->count(),
            'completas' => $items->whereNotNull('hora_salida')->count(),
        ];

        $turnos = Turno::where('estatus', true)
            ->orderBy('id')
            ->get(['id', 'nombre', 'hora_entrada', 'hora_salida', 'tolerancia_minutos']);

        // Consultar en bloque documentos del día y hora del 1er registro en auditoria_sellos por (user_id, dia)
        $docsPorUserFecha = [];
        $primerRegPorUserFecha = [];
        if ($items->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('auditoria_sellos')) {
            $userIds = $items->pluck('user_id')->unique()->values()->all();
            if (!empty($userIds)) {
                $rowsAud = \Illuminate\Support\Facades\DB::table('auditoria_sellos')
                    ->whereIn('user_id', $userIds)
                    ->whereRaw("COALESCE(accion, '') <> 'rotar_pagina'")
                    ->whereBetween('fecha_hora', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59'])
                    ->selectRaw('user_id, DATE(fecha_hora) as dia, COUNT(*) as docs, MIN(COALESCE(fecha_hora, created_at)) as primer_registro')
                    ->groupBy('user_id', \Illuminate\Support\Facades\DB::raw('DATE(fecha_hora)'))
                    ->get();
                foreach ($rowsAud as $ra) {
                    $k = $ra->user_id . '|' . $ra->dia;
                    $docsPorUserFecha[$k] = (int) $ra->docs;
                    $primerRegPorUserFecha[$k] = $ra->primer_registro ? (string) $ra->primer_registro : null;
                }
            }
        }

        $registros = $items->map(function (Asistencia $a) use ($docsPorUserFecha, $primerRegPorUserFecha) {
            $fechaStr = $a->fecha_laboral?->format('Y-m-d');
            $finalizo = $a->hora_salida !== null;
            $docsDia = $finalizo && $fechaStr
                ? ($docsPorUserFecha[$a->user_id . '|' . $fechaStr] ?? 0)
                : null;
            $primerReg = $fechaStr
                ? ($primerRegPorUserFecha[$a->user_id . '|' . $fechaStr] ?? null)
                : null;

            return [
                'id'                    => $a->id,
                'fecha_laboral'         => $fechaStr,
                'user_id'               => $a->user_id,
                'user_name'             => $a->usuario?->name ?? ('Usuario #' . $a->user_id),
                'user_login'            => $a->usuario?->user ?? '',
                'turno_id'              => $a->usuario?->turno_id ?? $a->turno_id,
                'turno_nombre'          => $a->usuario?->turnoRelacion?->nombre ?? $a->usuario?->turno ?? $a->turno_nombre ?? $a->turno?->nombre ?? 'Sin turno',
                'hora_entrada_esperada' => ($a->usuario?->turnoRelacion?->hora_entrada ?? $a->hora_entrada_esperada)
                    ? substr((string) ($a->usuario?->turnoRelacion?->hora_entrada ?? $a->hora_entrada_esperada), 0, 5)
                    : '',
                'hora_entrada'          => $a->hora_entrada?->format('Y-m-d H:i:s'),
                'hora_primer_registro'  => $primerReg,
                'hora_salida'           => $a->hora_salida?->format('Y-m-d H:i:s'),
                'minutos_retardo'       => (int) $a->minutos_retardo,
                'minutos_trabajados'    => $a->minutos_trabajados,
                'horas_trabajadas'      => $a->horas_trabajadas_texto,
                'estatus'               => $a->estatus,
                'estatus_etiqueta'      => $a->estatus_etiqueta,
                'finalizo'              => $finalizo,
                'documentos_dia'        => $docsDia,
                'dedo'                  => $a->huella ? "{$a->huella->dedo_nombre} ({$a->huella->numero_muestra}/3)" : 'Manual',
                'dispositivo_entrada'   => $a->dispositivo_entrada ?? '',
                'dispositivo_salida'    => $a->dispositivo_salida ?? '',
                'observaciones'         => $a->observaciones ?? '',
            ];
        })->values()->all();

        return compact('registros', 'kpis', 'turnos', 'fechaInicio', 'fechaFin', 'turnoId', 'estatus');
    }

    private function extraerHora($value): string
    {
        if ($value === null) {
            return '';
        }
        $text = trim((string) $value);
        if ($text === '' || in_array(mb_strtolower($text, 'UTF-8'), ['pendiente', 'en turno', 'none', 'null', '—', '-'], true)) {
            return '';
        }
        if (str_contains($text, ' ')) {
            $partes = explode(' ', $text);
            $text = trim((string) end($partes));
        }
        if (str_contains($text, 'T')) {
            $partes = explode('T', $text);
            $text = substr(trim((string) end($partes)), 0, 8);
        }
        return $text;
    }

    private function formatearFechaCabecera(string $isoDate): string
    {
        $ts = strtotime(substr($isoDate, 0, 10));
        return $ts !== false ? date('d-m-Y', $ts) : $isoDate;
    }

    private function colorTurno(string $turnoUpper): string
    {
        foreach (self::SHIFT_FILL_COLORS as $key => $hex) {
            if (str_contains($turnoUpper, $key)) {
                return $hex;
            }
        }
        return self::DEFAULT_ROW_FILL_COLOR;
    }

    private function pesoTurno(string $turnoUpper): int
    {
        foreach (self::SHIFT_SORT_ORDER as $key => $rank) {
            if (str_contains($turnoUpper, $key)) {
                return $rank;
            }
        }
        return 99;
    }
}
