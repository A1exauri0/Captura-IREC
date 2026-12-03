@extends('layouts.crud')

@section('titulo', 'Asistencias y Reportes Biométricos')
@section('crud_modulo', 'Administración · Control de Asistencia')
@section('crud_titulo', 'Asistencias y Reportes (Excel / CSV)')
@section('crud_subtitulo', 'Consulta el historial de entradas/salidas biométricas y exporta el reporte matriz RE/RS en Excel (.xlsx) o el CSV detallado.')

@section('crud_acciones')
    <a href="{{ route('admin.asistencias.exportar_csv', request()->query()) }}"
       id="btnExportarCsvTop"
       class="btn btn-secondary font-weight-bold"
       style="background-color:#475569;border-color:#475569;">
        <i class="fa-solid fa-file-csv mr-1"></i> CSV Detallado
    </a>
    <a href="{{ route('admin.asistencias.exportar_excel', request()->query()) }}"
       id="btnExportarExcelTop"
       class="btn btn-success font-weight-bold"
       style="background-color:#059669;border-color:#059669;">
        <i class="fa-solid fa-file-excel mr-1"></i> Exportar Excel (.xlsx)
    </a>
@endsection

@section('contenido')
    @if(session('error'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-triangle-exclamation mr-1"></i> {{ session('error') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Cerrar">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif

    <!-- 1. Tarjetas KPI -->
    <div class="row mb-3">
        <div class="col-6 col-md mb-2">
            <div class="card border shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-uppercase text-muted font-weight-bold" style="font-size:0.7rem;">Total Registros</div>
                    <div class="h4 font-weight-bold text-dark mb-0">{{ $kpis['total'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md mb-2">
            <div class="card border shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-uppercase text-muted font-weight-bold" style="font-size:0.7rem;">A Tiempo</div>
                    <div class="h4 font-weight-bold mb-0" style="color:#059669;">{{ $kpis['a_tiempo'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md mb-2">
            <div class="card border shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-uppercase text-muted font-weight-bold" style="font-size:0.7rem;">Retardos</div>
                    <div class="h4 font-weight-bold mb-0" style="color:#b45309;">{{ $kpis['retardos'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md mb-2">
            <div class="card border shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-uppercase text-muted font-weight-bold" style="font-size:0.7rem;">En Turno</div>
                    <div class="h4 font-weight-bold mb-0" style="color:#034d6d;">{{ $kpis['en_turno'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md mb-2">
            <div class="card border shadow-sm h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-uppercase text-muted font-weight-bold" style="font-size:0.7rem;">Completas</div>
                    <div class="h4 font-weight-bold mb-0" style="color:#334155;">{{ $kpis['completas'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Barra de filtros y exportación -->
    <div class="card shadow-sm mb-3">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('admin.asistencias.index') }}" id="formFiltrosAsistencia" class="row align-items-end">
                <div class="col-sm-6 col-md-2 mb-2">
                    <label for="fecha_inicio" class="small font-weight-bold mb-1">Desde:</label>
                    <input type="date" id="fecha_inicio" name="fecha_inicio" value="{{ $fechaInicio }}" class="form-control form-control-sm">
                </div>
                <div class="col-sm-6 col-md-2 mb-2">
                    <label for="fecha_fin" class="small font-weight-bold mb-1">Hasta:</label>
                    <input type="date" id="fecha_fin" name="fecha_fin" value="{{ $fechaFin }}" class="form-control form-control-sm">
                </div>
                <div class="col-sm-6 col-md-2 mb-2">
                    <label for="turno_id" class="small font-weight-bold mb-1">Turno:</label>
                    <select id="turno_id" name="turno_id" class="form-control form-control-sm">
                        <option value="">Todos</option>
                        @foreach($turnos as $t)
                            <option value="{{ $t->id }}" {{ (string) $turnoId === (string) $t->id ? 'selected' : '' }}>
                                {{ $t->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-md-2 mb-2">
                    <label for="estatus" class="small font-weight-bold mb-1">Estatus:</label>
                    <select id="estatus" name="estatus" class="form-control form-control-sm">
                        <option value="">Todos</option>
                        <option value="a_tiempo" {{ $estatus === 'a_tiempo' ? 'selected' : '' }}>A tiempo</option>
                        <option value="retardo" {{ $estatus === 'retardo' ? 'selected' : '' }}>Retardo</option>
                    </select>
                </div>
                <div class="col-12 col-md-4 mb-2 d-flex flex-wrap justify-content-md-end" style="gap: 6px;">
                    <button type="submit" class="btn btn-sm btn-primary font-weight-bold" style="background-color:#034d6d;border-color:#034d6d;">
                        <i class="fa-solid fa-magnifying-glass mr-1"></i> Consultar
                    </button>
                    <button type="button" id="btnExportarCsvBar" class="btn btn-sm btn-secondary font-weight-bold" style="background-color:#475569;border-color:#475569;">
                        <i class="fa-solid fa-file-csv mr-1"></i> CSV Detallado
                    </button>
                    <button type="button" id="btnExportarExcelBar" class="btn btn-sm btn-success font-weight-bold" style="background-color:#059669;border-color:#059669;">
                        <i class="fa-solid fa-file-excel mr-1"></i> Exportar Excel (.xlsx)
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- 3. Tabla de registros -->
    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="font-weight-bold"><i class="fa-solid fa-fingerprint mr-2 text-sky-700"></i>Historial de Asistencias</span>
            <span class="badge badge-info">{{ count($registros) }} registro(s)</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0" style="font-size: 0.84rem;">
                    <thead class="bg-light text-uppercase" style="font-size: 0.72rem;">
                        <tr>
                            <th>Fecha</th>
                            <th>Usuario</th>
                            <th>Turno</th>
                            <th class="text-center">Entrada</th>
                            <th class="text-center">1er Registro</th>
                            <th class="text-center">Salida</th>
                            <th class="text-center">Retardo</th>
                            <th class="text-center">Laborado</th>
                            <th class="text-center">Estatus</th>
                            <th>Dedo / Estación</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($registros as $reg)
                            @php
                                $entradaH = !empty($reg['hora_entrada']) ? substr($reg['hora_entrada'], -8) : '--:--';
                                $primerRegH = !empty($reg['hora_primer_registro']) ? substr($reg['hora_primer_registro'], -8) : '--:--';
                                $finalizo = !empty($reg['hora_salida']);
                                $salidaH = $finalizo ? substr($reg['hora_salida'], -8) : '--:--';
                                $retMin = (int) ($reg['minutos_retardo'] ?? 0);
                                $est = $reg['estatus'] ?? '';
                                $esRetardo = $est === 'retardo' || $retMin > 0;
                                $claseEntrada = $esRetardo ? 'text-danger font-weight-bold' : 'text-success font-weight-bold';
                                $docsDia = $reg['documentos_dia'] ?? null;
                            @endphp
                            <tr>
                                <td class="font-mono">{{ $reg['fecha_laboral'] ?? '' }}</td>
                                <td class="font-weight-bold text-dark">{{ $reg['user_name'] ?? '' }}</td>
                                <td><span class="font-weight-bold" style="color:#034d6d;">{{ $reg['turno_nombre'] ?? '' }}</span></td>
                                <td class="text-center font-mono {{ $claseEntrada }}" title="{{ $esRetardo ? 'Retardo (+' . $retMin . ' min)' : 'A tiempo' }}">{{ $entradaH }}</td>
                                <td class="text-center font-mono {{ $primerRegH !== '--:--' ? 'text-primary font-weight-bold' : 'text-muted' }}" title="Hora del 1er registro en auditoria_sellos">{{ $primerRegH }}</td>
                                <td class="text-center font-mono {{ $finalizo ? 'text-dark font-weight-bold' : 'text-muted' }}">{{ $salidaH }}</td>
                                <td class="text-center font-mono {{ $retMin > 0 ? 'text-danger font-weight-bold' : 'text-muted' }}">
                                    {{ $retMin > 0 ? '+' . $retMin . 'm' : '0m' }}
                                </td>
                                <td class="text-center font-mono text-muted">{{ $reg['horas_trabajadas'] ?: '-' }}</td>
                                <td class="text-center">
                                    @if($finalizo)
                                        <span class="badge badge-secondary">Finalizó</span>
                                        @if($docsDia !== null)
                                            <div class="text-muted font-weight-bold" style="font-size: 0.72rem;">{{ number_format((int) $docsDia) }} docs</div>
                                        @endif
                                    @else
                                        <span class="badge badge-info">En turno</span>
                                    @endif
                                </td>
                                <td class="text-muted small">{{ trim(($reg['dedo'] ?? '') . ' · ' . ($reg['dispositivo_entrada'] ?? ''), ' ·') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-4">
                                    No hay registros de asistencia para los filtros seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const urlExcelBase = @json(route('admin.asistencias.exportar_excel'));
            const urlCsvBase = @json(route('admin.asistencias.exportar_csv'));

            function construirQueryFiltros() {
                const params = new URLSearchParams();
                const fIni = document.getElementById('fecha_inicio')?.value || '';
                const fFin = document.getElementById('fecha_fin')?.value || '';
                const tId = document.getElementById('turno_id')?.value || '';
                const est = document.getElementById('estatus')?.value || '';
                if (fIni) params.set('fecha_inicio', fIni);
                if (fFin) params.set('fecha_fin', fFin);
                if (tId) params.set('turno_id', tId);
                if (est) params.set('estatus', est);
                return params.toString();
            }

            function descargarConFiltros(baseUrl) {
                const qs = construirQueryFiltros();
                window.location.href = qs ? `${baseUrl}?${qs}` : baseUrl;
            }

            document.getElementById('btnExportarExcelBar')?.addEventListener('click', () => descargarConFiltros(urlExcelBase));
            document.getElementById('btnExportarCsvBar')?.addEventListener('click', () => descargarConFiltros(urlCsvBase));
            document.getElementById('btnExportarExcelTop')?.addEventListener('click', (e) => {
                e.preventDefault();
                descargarConFiltros(urlExcelBase);
            });
            document.getElementById('btnExportarCsvTop')?.addEventListener('click', (e) => {
                e.preventDefault();
                descargarConFiltros(urlCsvBase);
            });
        });
    </script>
@endsection
