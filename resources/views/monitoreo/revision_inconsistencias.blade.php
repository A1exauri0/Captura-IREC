@extends('layouts.crud')

@section('titulo', 'Revisión de Inconsistencias')
@section('crud_modulo', 'Supervisión Documental')
@section('crud_titulo', 'Revisión de Inconsistencias (Catálogo R01–R09)')
@section('crud_subtitulo', 'Gestiona los documentos marcados con inconsistencia por los capturistas y da seguimiento a su acción correctiva.')

@section('contenido')
    <!-- Pestañas por tipo de inconsistencia (Todas / Imágenes / Criterios-Indexación) -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 8px;">
        <div class="d-flex flex-wrap" style="gap: 8px;">
            <a href="{{ route('admin.inconsistencias.index', ['tipo' => $tipo, 'estado' => $estado, 'buscar' => $buscar]) }}"
               class="btn btn-sm font-weight-bold {{ empty($tipoInc) ? 'btn-primary' : 'btn-light border' }}"
               style="{{ empty($tipoInc) ? 'background-color:#034d6d;border-color:#034d6d;' : '' }}">
                Todas
                <span class="badge badge-light ml-1">{{ number_format($contadoresTipo['total'] ?? 0) }}</span>
            </a>
            <a href="{{ route('admin.inconsistencias.index', ['tipo' => $tipo, 'tipo_inc' => 'imagenes', 'estado' => $estado, 'buscar' => $buscar]) }}"
               class="btn btn-sm font-weight-bold {{ ($tipoInc ?? '') === 'imagenes' ? 'btn-warning text-dark' : 'btn-light border' }}"
               style="{{ ($tipoInc ?? '') === 'imagenes' ? 'background-color:#eab308;border-color:#eab308;color:#1e293b;' : '' }}">
                <i class="fa-solid fa-image mr-1"></i> Inc. Imágenes
                <span class="badge badge-light ml-1">{{ number_format($contadoresTipo['imagenes'] ?? 0) }}</span>
            </a>
            <a href="{{ route('admin.inconsistencias.index', ['tipo' => $tipo, 'tipo_inc' => 'indexacion', 'estado' => $estado, 'buscar' => $buscar]) }}"
               class="btn btn-sm font-weight-bold {{ ($tipoInc ?? '') === 'indexacion' ? 'text-white' : 'btn-light border' }}"
               style="{{ ($tipoInc ?? '') === 'indexacion' ? 'background-color:#f97316;border-color:#f97316;' : '' }}">
                <i class="fa-solid fa-list-check mr-1"></i> Inc. Criterios (Indexación)
                <span class="badge badge-light ml-1">{{ number_format($contadoresTipo['indexacion'] ?? 0) }}</span>
            </a>
        </div>
        <span class="badge badge-warning px-2.5 py-1.5 text-xs">
            Pendientes Sellos: {{ number_format($contadores['sellos'] ?? 0) }}
        </span>
    </div>

    <!-- Filtros -->
    <form method="GET" action="{{ route('admin.inconsistencias.index') }}" class="card border-0 shadow-sm mb-3">
        <input type="hidden" name="tipo" value="{{ $tipo }}">
        <div class="card-body py-2.5 d-flex flex-wrap align-items-end" style="gap: 10px;">
            <div>
                <label class="text-xs font-weight-bold mb-1 d-block">Tipo de Inconsistencia</label>
                <select name="tipo_inc" class="form-control form-control-sm">
                    <option value="">Todas</option>
                    <option value="imagenes" {{ ($tipoInc ?? '') === 'imagenes' ? 'selected' : '' }}>Inc. Imágenes</option>
                    <option value="indexacion" {{ ($tipoInc ?? '') === 'indexacion' ? 'selected' : '' }}>Inc. Criterios (Indexación)</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-weight-bold mb-1 d-block">Código</label>
                <select name="codigo" class="form-control form-control-sm">
                    <option value="">Todos los códigos</option>
                    @foreach($catalogo as $c)
                        <option value="{{ $c->codigo }}" {{ $codigo === $c->codigo ? 'selected' : '' }}>
                            [{{ $c->tipo === 'indexacion' ? 'Criterios' : 'Imágenes' }}] {{ $c->codigo }} — {{ $c->motivo_rechazo }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="text-xs font-weight-bold mb-1 d-block">Estado</label>
                <select name="estado" class="form-control form-control-sm">
                    <option value="">Todos</option>
                    <option value="pendiente" {{ $estado === 'pendiente' ? 'selected' : '' }}>Pendiente</option>
                    <option value="en_revision" {{ $estado === 'en_revision' ? 'selected' : '' }}>En Revisión</option>
                    <option value="reescaneo_solicitado" {{ $estado === 'reescaneo_solicitado' ? 'selected' : '' }}>Reescaneo Solicitado</option>
                    <option value="resuelta" {{ $estado === 'resuelta' ? 'selected' : '' }}>Resuelta</option>
                </select>
            </div>
            <div style="min-width: 240px; flex: 1 1 240px;">
                <label class="text-xs font-weight-bold mb-1 d-block">Buscar PDF / Capturista</label>
                <input type="text" name="buscar" value="{{ $buscar ?? '' }}" class="form-control form-control-sm" placeholder="Nombre del PDF, ruta, nota o capturista...">
            </div>
            <button type="submit" class="btn btn-primary btn-sm font-weight-bold" style="background-color:#034d6d;border-color:#034d6d;">
                <i class="fa-solid fa-magnifying-glass mr-1"></i> Filtrar
            </button>
            <a href="{{ route('admin.inconsistencias.index', ['tipo' => $tipo]) }}" class="btn btn-light border btn-sm" title="Limpiar filtros">
                <i class="fa-solid fa-eraser"></i>
            </a>
        </div>
    </form>

    <!-- Tabla de inconsistencias -->
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 text-sm">
                <thead class="bg-slate-50 text-slate-600 text-xs uppercase">
                    <tr>
                        <th class="px-3">ID / Fecha</th>
                        <th>Código y Motivo</th>
                        <th>Acción Correctiva</th>
                        <th>Archivo / Ruta Origen</th>
                        <th class="text-center">PDF</th>
                        <th>Capturista</th>
                        <th>Estado</th>
                        <th class="text-right px-3">Resolver</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($registros as $r)
                        @php
                            $rutaCompleta = $r->ruta_origen ?: $r->ruta;
                            $urlPdfInc = route('admin.inconsistencias.ver_pdf', [$tipo, $r->id]);
                        @endphp
                        <tr>
                            <td class="px-3 text-xs">
                                <div class="font-weight-bold">#{{ $r->id }}</div>
                                <div class="text-muted">{{ $r->fecha_hora }}</div>
                            </td>
                            <td>
                                @php
                                    $listaInc = $inconsistenciasPorAudId[$r->id] ?? [];
                                @endphp
                                @if(!empty($listaInc))
                                    <div class="d-flex flex-column" style="gap: 4px;">
                                        @foreach($listaInc as $incItem)
                                            @php $esCritItem = (($incItem->tipo ?? 'imagenes') === 'indexacion'); @endphp
                                            <div>
                                                <span class="badge font-weight-bold mr-1" style="{{ $esCritItem ? 'background-color:#ffedd5;color:#c2410c;border:1px solid #fdba74;' : 'background-color:#fef9c3;color:#a16207;border:1px solid #fde047;' }}">
                                                    {{ $esCritItem ? 'Criterios' : 'Imágenes' }}
                                                </span>
                                                <span class="badge badge-warning font-weight-bold mr-1">{{ $incItem->codigo }}</span>
                                                <span class="text-xs font-weight-bold text-slate-800">{{ $incItem->motivo_rechazo ?: $incItem->codigo }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    @php $esCriterio = (($r->inconsistencia_tipo ?? 'imagenes') === 'indexacion'); @endphp
                                    <span class="badge font-weight-bold mr-1" style="{{ $esCriterio ? 'background-color:#ffedd5;color:#c2410c;border:1px solid #fdba74;' : 'background-color:#fef9c3;color:#a16207;border:1px solid #fde047;' }}">
                                        {{ $esCriterio ? 'Criterios' : 'Imágenes' }}
                                    </span>
                                    <span class="badge badge-warning font-weight-bold mr-1">{{ $r->inconsistencia_codigo ?: 'N/A' }}</span>
                                    <span class="text-xs font-weight-bold text-slate-800">{{ $r->motivo_rechazo ?: $r->detalles }}</span>
                                @endif
                                @if($r->inconsistencia_comentario)
                                    <div class="text-xs text-muted mt-1">Nota: {{ $r->inconsistencia_comentario }}</div>
                                @endif
                            </td>
                            <td class="text-xs text-sky-800 font-weight-bold">{{ $r->accion_correctiva ?: '-' }}</td>
                            <td class="text-xs">
                                <div class="font-weight-bold">{{ $r->archivo_original }}</div>
                                @if(!empty($r->archivo_nuevo) && $r->archivo_nuevo !== $r->archivo_original)
                                    <div class="text-emerald-700 font-weight-bold mt-0.5" title="Nombre capturado del sello">
                                        <i class="fa-solid fa-arrow-right mr-1"></i>{{ $r->archivo_nuevo }}
                                    </div>
                                @endif
                                <code class="text-muted" style="word-break: break-all;">{{ $rutaCompleta }}</code>
                            </td>
                            <td class="text-center text-nowrap">
                                <button type="button"
                                    class="btn btn-xs btn-outline-danger font-weight-bold btn-ver-pdf-inconsistencia"
                                    data-url-pdf="{{ $urlPdfInc }}"
                                    data-ruta-origen="{{ $rutaCompleta }}"
                                    data-nombre="{{ $r->archivo_original }}"
                                    data-codigo="{{ $r->inconsistencia_codigo ?: 'N/A' }}"
                                    data-motivo="{{ $r->motivo_rechazo ?: $r->detalles }}"
                                    data-comentario="{{ $r->inconsistencia_comentario ?: '' }}"
                                    data-accion="{{ $r->accion_correctiva ?: '-' }}"
                                    data-capturista="{{ $r->usuario_nombre ?: ('Usuario #' . $r->user_id) }}"
                                    data-fecha="{{ $r->fecha_hora }}"
                                    title="Abrir PDF en visor modal (VPN Directo o Caché SSD)">
                                    <i class="fa-solid fa-file-pdf mr-1"></i>Ver PDF
                                </button>
                            </td>
                            <td class="text-xs">{{ $r->usuario_nombre ?: ('Usuario #' . $r->user_id) }}</td>
                            <td>
                                @php $est = $r->inconsistencia_estado ?: 'pendiente'; @endphp
                                <span class="badge {{ $est === 'resuelta' ? 'badge-success' : ($est === 'pendiente' ? 'badge-danger' : 'badge-info') }}">
                                    {{ strtoupper(str_replace('_', ' ', $est)) }}
                                </span>
                            </td>
                            <td class="text-right px-3">
                                <form method="POST" action="{{ route('admin.inconsistencias.actualizar', [$tipo, $r->id]) }}" class="d-inline-flex align-items-center" style="gap: 4px;">
                                    @csrf
                                    <select name="inconsistencia_estado" class="form-control form-control-sm" style="width: 145px;">
                                        <option value="pendiente" {{ $est === 'pendiente' ? 'selected' : '' }}>Pendiente</option>
                                        <option value="en_revision" {{ $est === 'en_revision' ? 'selected' : '' }}>En Revisión</option>
                                        <option value="reescaneo_solicitado" {{ $est === 'reescaneo_solicitado' ? 'selected' : '' }}>Reescaneo</option>
                                        <option value="resuelta" {{ $est === 'resuelta' ? 'selected' : '' }}>Resuelta</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-check"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">Sin inconsistencias registradas para este filtro.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($registros->hasPages())
            <div class="card-footer bg-white py-2">{{ $registros->links('pagination::bootstrap-4') }}</div>
        @endif
    </div>

    <x-modales.visor-pdf />
@endsection

@section('pos-script')
    <script>
        (function () {
            document.querySelectorAll('.btn-ver-pdf-inconsistencia').forEach(btn => {
                btn.addEventListener('click', function () {
                    if (typeof window.abrirModalVisorPdf !== 'function') return;
                    const comentario = this.dataset.comentario || '';
                    window.abrirModalVisorPdf({
                        titulo: 'Visor de PDF — Inconsistencia',
                        badgeTexto: this.dataset.codigo || 'N/A',
                        badgeClase: 'badge badge-warning font-weight-bold',
                        footerBg: '#fffbeb',
                        urlPdf: this.dataset.urlPdf || '',
                        rutaOrigen: this.dataset.rutaOrigen || '',
                        nombre: this.dataset.nombre || '-',
                        col1Titulo: 'Motivo / Nota',
                        col1Texto: this.dataset.motivo || '-',
                        col1Subtexto: comentario ? ('Nota: ' + comentario) : '',
                        col2Titulo: 'Acción Correctiva',
                        col2Texto: this.dataset.accion || '-',
                        col2Clase: 'font-weight-bold text-sky-800',
                        col3Titulo: 'Capturista / Fecha',
                        col3Texto: this.dataset.capturista || '-',
                        col3Subtexto: this.dataset.fecha || '',
                    });
                });
            });
        })();
    </script>
@endsection
