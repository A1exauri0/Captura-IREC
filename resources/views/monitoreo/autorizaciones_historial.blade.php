@extends('layouts.app')
@section('titulo', 'Historial de Autorizaciones Realizadas')

<style>
    .badge-pendiente { background-color: #fef3c7 !important; color: #92400e !important; border: 1px solid #fde68a !important; }
    .badge-autorizada { background-color: #d1fae5 !important; color: #065f46 !important; border: 1px solid #a7f3d0 !important; }
    .badge-rechazada { background-color: #fee2e2 !important; color: #991b1b !important; border: 1px solid #fecaca !important; }
    .table-auth-hist th {
        background-color: #034d6d;
        color: #ffffff;
        font-weight: 600;
        font-size: 0.8rem;
        vertical-align: middle;
        white-space: nowrap;
    }
    .table-auth-hist td {
        font-size: 0.82rem;
        vertical-align: middle;
    }
</style>

@section('contenido')
    <!-- Encabezado y Filtros -->
    <div class="card mb-3 border-0 shadow-sm">
        <div class="card-body py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: 10px;">
                <div>
                    <h1 class="h5 font-weight-bold m-0" style="color: #034d6d;">
                        <i class="fa-solid fa-clock-rotate-left mr-2"></i>HISTORIAL DE AUTORIZACIONES REALIZADAS
                    </h1>
                    <p class="text-xs text-muted m-0 mt-1">
                        Registro histórico completo de solicitudes autorizadas, rechazadas y pendientes con visor PDF integrado.
                    </p>
                </div>
                <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                    <span class="badge badge-autorizada px-2.5 py-1.5">
                        <i class="fa-solid fa-check-circle mr-1"></i> Autorizadas: {{ number_format($resumen['autorizadas']) }}
                    </span>
                    <span class="badge badge-rechazada px-2.5 py-1.5">
                        <i class="fa-solid fa-times-circle mr-1"></i> Rechazadas: {{ number_format($resumen['rechazadas']) }}
                    </span>
                    <span class="badge badge-pendiente px-2.5 py-1.5">
                        <i class="fa-solid fa-clock mr-1"></i> Pendientes: {{ number_format($resumen['pendientes']) }}
                    </span>
                    <a href="{{ route('admin.autorizaciones.index') }}"
                       class="btn btn-sm btn-outline-primary font-weight-bold">
                        <i class="fa-solid fa-shield-halved mr-1"></i> Tiempo Real
                    </a>
                </div>
            </div>

            <form method="GET" action="{{ route('admin.autorizaciones.historial') }}">
                <div class="row align-items-end">
                    <div class="col-sm-6 col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Estado:</label>
                        <select name="estado" class="form-control form-control-sm">
                            <option value="resueltas" {{ $estado === 'resueltas' ? 'selected' : '' }}>Resueltas (Aut. / Rech.)</option>
                            <option value="autorizada" {{ $estado === 'autorizada' ? 'selected' : '' }}>Solo Autorizadas</option>
                            <option value="rechazada" {{ $estado === 'rechazada' ? 'selected' : '' }}>Solo Rechazadas</option>
                            <option value="pendiente" {{ $estado === 'pendiente' ? 'selected' : '' }}>Solo Pendientes</option>
                            <option value="todas" {{ $estado === 'todas' ? 'selected' : '' }}>Todas</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Tipo de Solicitud:</label>
                        <select name="tipo_peticion" class="form-control form-control-sm">
                            <option value="">Todos los tipos</option>
                            @foreach($tiposPeticion as $tp)
                                <option value="{{ $tp }}" {{ $tipo === $tp ? 'selected' : '' }}>{{ $tp }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Resuelto por:</label>
                        <select name="supervisor_id" class="form-control form-control-sm">
                            <option value="">Todos los supervisores</option>
                            @foreach($supervisores as $sup)
                                <option value="{{ $sup->id }}" {{ (string) $supervisorId === (string) $sup->id ? 'selected' : '' }}>
                                    {{ $sup->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Desde:</label>
                        <input type="date" name="fecha_inicio" value="{{ $fechaInicio }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-6 col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Hasta:</label>
                        <input type="date" name="fecha_fin" value="{{ $fechaFin }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-12 col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Buscar:</label>
                        <input type="text" name="buscar" value="{{ $buscar }}" class="form-control form-control-sm" placeholder="Archivo, capturista, motivo...">
                    </div>
                </div>
                <div class="d-flex justify-content-end mt-1" style="gap: 8px;">
                    <a href="{{ route('admin.autorizaciones.historial') }}" class="btn btn-sm btn-light border font-weight-bold">
                        <i class="fa-solid fa-eraser mr-1"></i> Limpiar
                    </a>
                    <button type="submit" class="btn btn-sm btn-primary font-weight-bold px-4" style="background-color:#034d6d;border-color:#034d6d;">
                        <i class="fa-solid fa-filter mr-1"></i> Filtrar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabla de Historial -->
    <div class="card border-0 shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="fa-solid fa-list-check mr-2 text-sky-700"></i>Registro de Autorizaciones</span>
            <span class="badge badge-info">
                Mostrando {{ $peticiones->firstItem() ?? 0 }}–{{ $peticiones->lastItem() ?? 0 }} de {{ number_format($peticiones->total()) }}
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-auth-hist mb-0">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 60px;">#ID</th>
                            <th>Capturista / Turno</th>
                            <th>Tipo / Acción</th>
                            <th>Archivo / Lote</th>
                            <th class="text-center">PDF</th>
                            <th>Motivo</th>
                            <th class="text-center">Estado</th>
                            <th>Resuelto Por / Observación</th>
                            <th class="text-center">Fechas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($peticiones as $p)
                            @php
                                $capturistaNombre = $p->solicitante->name ?? ('Capturista #' . $p->user_id);
                                $turnoNombre = $p->solicitante->turno ?? '-';
                                $supervisorNombre = $p->supervisor->name ?? '-';
                                $archivoNombre = $p->archivo_nombre ?: ($p->lote ?: ('Petición #' . $p->id));
                            @endphp
                            <tr>
                                <td class="text-center font-weight-bold text-slate-700">#{{ $p->id }}</td>
                                <td>
                                    <div class="font-weight-bold text-dark">{{ $capturistaNombre }}</div>
                                    <span class="badge badge-light border text-xs">{{ $turnoNombre }}</span>
                                </td>
                                <td>
                                    <span class="font-weight-bold text-sky-800">{{ $p->tipo_peticion }}</span>
                                    @if($p->accion_solicitada)
                                        <div class="text-xs text-muted">{{ $p->accion_solicitada }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="font-weight-bold text-dark">{{ $archivoNombre }}</div>
                                    <div class="text-xs text-muted">
                                        Lote: <strong>{{ $p->lote ?: 'N/A' }}</strong> ({{ $p->disco ?: 'N/A' }})
                                        @if($p->paginas)
                                            · {{ $p->paginas }} págs
                                        @endif
                                    </div>
                                    @if($p->ruta_origen)
                                        <div class="text-xs font-mono text-slate-500" style="max-width:250px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $p->ruta_origen }}">
                                            {{ $p->ruta_origen }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-center text-nowrap">
                                    <button type="button"
                                            class="btn btn-xs btn-outline-danger font-weight-bold btn-ver-pdf-historial"
                                            data-id="{{ $p->id }}"
                                            data-estado="{{ $p->estado }}"
                                            data-url-pdf="{{ route('admin.autorizaciones.ver_pdf', $p->id) }}"
                                            data-ruta-origen="{{ $p->ruta_origen ?? '' }}"
                                            data-nombre="{{ $archivoNombre }}"
                                            data-tipo="{{ $p->tipo_peticion }}"
                                            data-accion="{{ $p->accion_solicitada ?? '' }}"
                                            data-motivo="{{ $p->motivo ?? '—' }}"
                                            data-capturista="{{ $capturistaNombre }}"
                                            data-turno="{{ $turnoNombre }}"
                                            data-supervisor="{{ $supervisorNombre }}"
                                            data-comentario="{{ $p->comentario_resolucion ?? '' }}"
                                            data-creado="{{ $p->created_at ? $p->created_at->format('Y-m-d H:i:s') : '-' }}"
                                            data-resuelto="{{ $p->resuelto_en ? $p->resuelto_en->format('Y-m-d H:i:s') : '-' }}"
                                            title="Ver PDF en modal (VPN Directo o Caché SSD)">
                                        <i class="fa-solid fa-file-pdf mr-1"></i>Ver PDF
                                    </button>
                                </td>
                                <td class="small" style="max-width: 240px;">{{ $p->motivo ?: '—' }}</td>
                                <td class="text-center text-nowrap">
                                    @if($p->estado === 'autorizada')
                                        <span class="badge badge-autorizada px-2.5 py-1 rounded">
                                            <i class="fa-solid fa-check-circle mr-1"></i>AUTORIZADA
                                        </span>
                                    @elseif($p->estado === 'rechazada')
                                        <span class="badge badge-rechazada px-2.5 py-1 rounded">
                                            <i class="fa-solid fa-times-circle mr-1"></i>RECHAZADA
                                        </span>
                                    @else
                                        <span class="badge badge-pendiente px-2.5 py-1 rounded">
                                            <i class="fa-solid fa-clock mr-1"></i>PENDIENTE
                                        </span>
                                    @endif
                                </td>
                                <td style="max-width: 250px;">
                                    @if($p->estado !== 'pendiente')
                                        <div class="font-weight-bold text-slate-800">{{ $supervisorNombre }}</div>
                                        @if($p->comentario_resolucion)
                                            <div class="text-xs text-slate-600 italic mt-0.5">"{{ $p->comentario_resolucion }}"</div>
                                        @endif
                                    @else
                                        <span class="text-xs text-muted">Sin resolver</span>
                                    @endif
                                </td>
                                <td class="text-center text-nowrap text-xs text-muted">
                                    <div><strong>Sol:</strong> {{ $p->created_at ? $p->created_at->format('d/m/Y H:i') : '-' }}</div>
                                    @if($p->resuelto_en)
                                        <div class="text-slate-700"><strong>Res:</strong> {{ $p->resuelto_en->format('d/m/Y H:i') }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-inbox text-slate-300 text-2xl d-block mb-2"></i>
                                    No se encontraron autorizaciones con los filtros seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($peticiones->hasPages())
            <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">
                <span class="text-xs text-muted">
                    Página {{ $peticiones->currentPage() }} de {{ $peticiones->lastPage() }} ({{ number_format($peticiones->total()) }} registros)
                </span>
                <div>
                    {{ $peticiones->links('pagination::bootstrap-4') }}
                </div>
            </div>
        @endif
    </div>

    <x-modales.visor-pdf />

<script>
$(document).ready(function() {
    $(document).on('click', '.btn-ver-pdf-historial', function() {
        if (typeof window.abrirModalVisorPdf !== 'function') return;
        const d = this.dataset;

        let badgeClase = 'badge badge-warning font-weight-bold';
        let badgeTexto = 'PENDIENTE';
        let footerBg = '#fffbeb';
        if (d.estado === 'autorizada') {
            badgeClase = 'badge badge-success font-weight-bold';
            badgeTexto = 'AUTORIZADA';
            footerBg = '#f0fdf4';
        } else if (d.estado === 'rechazada') {
            badgeClase = 'badge badge-danger font-weight-bold';
            badgeTexto = 'RECHAZADA';
            footerBg = '#fef2f2';
        }

        window.abrirModalVisorPdf({
            titulo: `Visor de PDF — Autorización #${d.id}`,
            badgeTexto,
            badgeClase,
            footerBg,
            urlPdf: d.urlPdf,
            rutaOrigen: d.rutaOrigen || '',
            nombre: d.nombre || ('Petición #' + d.id),
            col1Titulo: 'Tipo / Motivo de Solicitud',
            col1Texto: `${d.tipo || 'Autorización'}: ${d.motivo || '—'}`,
            col1Subtexto: d.accion || '',
            col2Titulo: 'Capturista / Turno',
            col2Texto: d.capturista || '-',
            col2Subtexto: d.turno ? ('Turno: ' + d.turno) : '',
            col3Titulo: 'Resuelto por / Fecha',
            col3Texto: d.estado === 'pendiente' ? 'Pendiente' : (d.supervisor || '-'),
            col3Subtexto: d.comentario ? `${d.resuelto} · ${d.comentario}` : (d.resuelto !== '-' ? d.resuelto : d.creado),
        });
    });
});
</script>
@endsection
