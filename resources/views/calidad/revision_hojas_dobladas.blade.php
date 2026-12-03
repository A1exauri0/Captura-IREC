@extends('layouts.app')
@section('titulo', 'Revisión Hojas Dobladas')

@php
    $esAdminHd = auth()->user() && auth()->user()->hasAnyRole(['superadmin', 'administrador']);
@endphp

@section('contenido')
    <style>
        .table-hd th {
            background-color: #034d6d;
            color: #ffffff;
            font-weight: 600;
            font-size: 0.8rem;
            vertical-align: middle;
            white-space: nowrap;
        }

        .table-hd td {
            font-size: 0.82rem;
            vertical-align: middle;
        }

        .badge-hd-pendiente {
            background-color: #fef3c7 !important;
            color: #92400e !important;
            border: 1px solid #fde68a !important;
        }

        .badge-hd-resuelta {
            background-color: #d1fae5 !important;
            color: #065f46 !important;
            border: 1px solid #a7f3d0 !important;
        }

        .badge-hd-staging {
            background-color: #e0f2fe !important;
            color: #075985 !important;
            border: 1px solid #bae6fd !important;
        }
    </style>

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="fa-solid fa-triangle-exclamation mr-1"></i> {{ session('error') }}
            <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
        </div>
    @endif

    <div class="card mb-3 border-0 shadow-sm">
        <div class="card-body py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: 10px;">
                <div>
                    <h1 class="h5 font-weight-bold m-0" style="color: #034d6d;">
                        <i class="fa-solid fa-folder-open mr-2"></i>REVISIÓN HOJAS DOBLADAS
                    </h1>
                    <p class="text-xs text-muted m-0 mt-1">
                        Descarga los PDFs de <strong>Hojas Dobladas ({{ implode(', ', $codigosHd) }})</strong> (individual o
                        en ZIP), edítalos, súbelos a <code>storage</code> para revisión y aplícalos para actualizar el hash
                        en <code>indice_archivos_pdfs</code>.
                    </p>
                </div>
                <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                    <span class="badge badge-hd-pendiente px-2.5 py-1.5">
                        <i class="fa-solid fa-clock mr-1"></i> Pendientes: {{ number_format($contadores['pendiente']) }}
                    </span>
                    <span class="badge badge-hd-resuelta px-2.5 py-1.5">
                        <i class="fa-solid fa-check-circle mr-1"></i> Resueltas:
                        {{ number_format($contadores['resuelta']) }}
                    </span>
                    <span class="badge badge-hd-staging px-2.5 py-1.5">
                        <i class="fa-solid fa-cloud-arrow-up mr-1"></i> En Storage (por aplicar):
                        {{ number_format($totalSubidosStaging) }}
                    </span>
                </div>
            </div>

            <!-- Barra de acciones globales -->
            <div class="d-flex flex-wrap align-items-center justify-content-between bg-slate-50 border rounded p-2.5 mb-3"
                style="gap: 8px;">
                <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                    <button type="button" id="btnCachearTodosHd" class="btn btn-sm btn-outline-primary font-weight-bold">
                        <i class="fa-solid fa-hard-drive mr-1"></i> Cachear PDFs en Servidor
                    </button>
                    <a href="{{ route('admin.hojas_dobladas.descargar_zip', ['estado' => $estado, 'delegacion_id' => $delegacionId, 'q' => $q]) }}"
                        class="btn btn-sm btn-primary font-weight-bold"
                        style="background-color:#034d6d;border-color:#034d6d;">
                        <i class="fa-solid fa-file-zipper mr-1"></i> Descargar Todos (ZIP)
                    </a>
                </div>
                <div>
                    @if($esAdminHd && $totalSubidosStaging > 0)
                        <button type="button" id="btnAplicarTodosHd" class="btn btn-sm btn-success font-weight-bold">
                            <i class="fa-solid fa-check-double mr-1"></i> Aplicar Todos los Subidos ({{ $totalSubidosStaging }})
                        </button>
                    @endif
                </div>
            </div>

            <!-- Filtros -->
            <form method="GET" action="{{ route('admin.hojas_dobladas.index') }}">
                <div class="row align-items-end">
                    <div class="col-sm-6 col-md-3 mb-2">
                        <label class="small font-weight-bold mb-1">Estado:</label>
                        <select name="estado" id="filtroEstadoHd" class="form-control form-control-sm">
                            <option value="pendiente" {{ $estado === 'pendiente' ? 'selected' : '' }}>Pendientes</option>
                            <option value="resuelta" {{ $estado === 'resuelta' ? 'selected' : '' }}>Resueltas</option>
                            <option value="todos" {{ $estado === 'todos' ? 'selected' : '' }}>Todas</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-3 mb-2">
                        <label class="small font-weight-bold mb-1">Delegación:</label>
                        <select name="delegacion_id" class="form-control form-control-sm">
                            <option value="">Todas las delegaciones</option>
                            @foreach($delegaciones as $del)
                                <option value="{{ $del->id }}" {{ (string) $delegacionId === (string) $del->id ? 'selected' : '' }}>
                                    {{ $del->clave ? ($del->clave . ' - ') : '' }}{{ $del->nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-12 col-md-4 mb-2">
                        <label class="small font-weight-bold mb-1">Buscar:</label>
                        <input type="text" name="q" value="{{ $q }}" class="form-control form-control-sm"
                            placeholder="Archivo, lote, hash o comentario...">
                    </div>
                    <div class="col-sm-12 col-md-2 mb-2 d-flex" style="gap: 6px;">
                        <button type="submit" class="btn btn-sm btn-primary font-weight-bold flex-fill"
                            style="background-color:#034d6d;border-color:#034d6d;">
                            <i class="fa-solid fa-filter mr-1"></i> Filtrar
                        </button>
                        <a href="{{ route('admin.hojas_dobladas.index') }}" class="btn btn-sm btn-light border"
                            title="Limpiar filtros">
                            <i class="fa-solid fa-eraser"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabla de Registros -->
    <div class="card border-0 shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="fa-solid fa-layer-group mr-2 text-sky-700"></i>Expedientes con Hojas Dobladas</span>
            <span class="badge badge-info">
                Mostrando {{ $registros->firstItem() ?? 0 }}–{{ $registros->lastItem() ?? 0 }} de
                {{ number_format($registros->total()) }}
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-hd mb-0">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 55px;">#ID</th>
                            <th>Archivo / Lote</th>
                            <th>Delegación / Capturista</th>
                            <th>Comentario</th>
                            <th>Hash Actual</th>
                            <th class="text-center">Estado / Storage</th>
                            <th class="text-center" style="width: 280px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($registros as $r)
                            @php
                                $esResuelta = ($r->inconsistencia_estado === 'resuelta');
                                $nombrePdf = $r->archivo_original ?: ($r->archivo_nuevo ?: ('Registro #' . $r->id));
                                $rutaOrigen = $r->ruta_origen ?: ($r->ruta ?: '');
                                $hashActual = $r->hash_nuevo ?: ($r->hash ?: '');
                                $info = $estadoPorId[$r->id] ?? ['en_cache' => false, 'staging' => null, 'indice_pdf_id' => 0];
                                $staging = $info['staging'];
                            @endphp
                            <tr>
                                <td class="text-center font-weight-bold text-slate-700">#{{ $r->id }}</td>
                                <td>
                                    <div class="font-weight-bold text-dark">{{ $nombrePdf }}</div>
                                    <div class="text-xs text-muted d-flex flex-wrap align-items-center" style="gap: 6px;">
                                        <span>Lote: <strong>{{ $r->lote ?: 'N/A' }}</strong></span>
                                        @if($r->paginas)
                                            <span>· {{ $r->paginas }} págs</span>
                                        @endif
                                        @if($info['en_cache'])
                                            <span class="badge badge-success" style="font-size: 0.65rem;">
                                                <i class="fa-solid fa-hard-drive mr-1"></i>En Caché
                                            </span>
                                        @else
                                            <span class="badge badge-light border text-muted" style="font-size: 0.65rem;">
                                                Sin caché
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="font-weight-bold text-slate-800">
                                        {{ $r->delegacion->nombre ?? 'Sin delegación' }}</div>
                                    <div class="text-xs text-muted">
                                        {{ $r->usuario->name ?? ('Usuario #' . $r->user_id) }}
                                        @if($r->turno)
                                            · {{ $r->turno }}
                                        @endif
                                    </div>
                                </td>
                                <td class="small" style="max-width: 220px;">
                                    <span class="badge badge-danger mr-1">{{ $r->inconsistencia_codigo ?: 'HD' }}</span>
                                    {{ $r->inconsistencia_comentario ?: ($r->detalles ?: '—') }}
                                </td>
                                <td>
                                    @if($hashActual)
                                        <code class="text-xs text-slate-700"
                                            title="{{ $hashActual }}">{{ substr($hashActual, 0, 12) }}…</code>
                                        @if($r->hash_anterior && $r->hash_anterior !== $hashActual)
                                            <div class="text-xs text-emerald-700" title="Anterior: {{ $r->hash_anterior }}">
                                                <i class="fa-solid fa-arrows-rotate mr-0.5"></i>Actualizado
                                            </div>
                                        @endif
                                    @else
                                        <span class="text-xs text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($esResuelta)
                                        <span class="badge badge-hd-resuelta px-2 py-1 rounded d-inline-block">
                                            <i class="fa-solid fa-check-circle mr-1"></i>RESUELTA
                                        </span>
                                    @else
                                        <span class="badge badge-hd-pendiente px-2 py-1 rounded d-inline-block">
                                            <i class="fa-solid fa-clock mr-1"></i>PENDIENTE
                                        </span>
                                    @endif

                                    @if($staging)
                                        <div class="mt-1">
                                            <span class="badge badge-hd-staging px-2 py-1 rounded d-inline-block"
                                                title="Subido por {{ $staging['subido_por'] ?? '-' }} el {{ $staging['subido_en'] ?? '-' }} | Nuevo hash: {{ $staging['hash_nuevo'] ?? '-' }}">
                                                <i class="fa-solid fa-cloud-arrow-up mr-1"></i>Subido
                                                ({{ $staging['size_mb'] ?? 0 }} MB)
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <div class="d-flex flex-wrap justify-content-center" style="gap: 5px;">
                                        <!-- Ver original -->
                                        <button type="button"
                                            class="btn btn-xs btn-outline-secondary font-weight-bold btn-ver-pdf-hd"
                                            data-id="{{ $r->id }}" data-nombre="{{ $nombrePdf }}"
                                            data-ruta-origen="{{ $rutaOrigen }}"
                                            data-url-pdf="{{ route('admin.hojas_dobladas.ver_pdf', $r->id) }}"
                                            data-version="original" data-capturista="{{ $r->usuario->name ?? '-' }}"
                                            data-delegacion="{{ $r->delegacion->nombre ?? '-' }}"
                                            data-comentario="{{ $r->inconsistencia_comentario ?: 'Hojas dobladas' }}"
                                            title="Ver PDF original en modal">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>

                                        <!-- Descargar individual -->
                                        <a href="{{ route('admin.hojas_dobladas.descargar', $r->id) }}"
                                            class="btn btn-xs btn-outline-primary font-weight-bold"
                                            title="Descargar PDF individual">
                                            <i class="fa-solid fa-download mr-1"></i>PDF
                                        </a>

                                        <!-- Subir PDF editado a storage -->
                                        <button type="button" class="btn btn-xs btn-info font-weight-bold btn-abrir-subir-hd"
                                            data-id="{{ $r->id }}" data-nombre="{{ $nombrePdf }}"
                                            data-url-subir="{{ route('admin.hojas_dobladas.subir_pdf', $r->id) }}"
                                            title="Subir PDF editado a storage (antes de reemplazar)">
                                            <i
                                                class="fa-solid fa-upload mr-1"></i>{{ $staging ? 'Reemplazar subida' : 'Subir editado' }}
                                        </button>

                                        @if($staging)
                                            <!-- Ver PDF editado subido en storage -->
                                            <button type="button"
                                                class="btn btn-xs btn-outline-success font-weight-bold btn-ver-pdf-hd"
                                                data-id="{{ $r->id }}" data-nombre="EDITADO — {{ $nombrePdf }}" data-ruta-origen=""
                                                data-url-pdf="{{ route('admin.hojas_dobladas.ver_pdf', ['id' => $r->id, 'version' => 'editado']) }}"
                                                data-version="editado" data-capturista="{{ $staging['subido_por'] ?? '-' }}"
                                                data-delegacion="{{ $r->delegacion->nombre ?? '-' }}"
                                                data-comentario="Subido a storage el {{ $staging['subido_en'] ?? '-' }} ({{ $staging['size_mb'] ?? 0 }} MB)"
                                                title="Previsualizar PDF editado en storage">
                                                <i class="fa-solid fa-file-circle-check"></i>
                                            </button>

                                            @if($esAdminHd)
                                                <!-- Aplicar reemplazo definitivo y actualizar hash (solo administradores) -->
                                                <button type="button" class="btn btn-xs btn-success font-weight-bold btn-aplicar-hd"
                                                    data-id="{{ $r->id }}" data-nombre="{{ $nombrePdf }}"
                                                    data-url-aplicar="{{ route('admin.hojas_dobladas.aplicar', $r->id) }}"
                                                    title="Reemplazar PDF definitivo y actualizar hash en indice_archivos_pdfs">
                                                    <i class="fa-solid fa-check mr-1"></i>Aplicar
                                                </button>
                                            @endif

                                            <!-- Descartar archivo subido en storage -->
                                            <button type="button"
                                                class="btn btn-xs btn-outline-danger font-weight-bold btn-descartar-hd"
                                                data-id="{{ $r->id }}" data-nombre="{{ $nombrePdf }}"
                                                data-url-descartar="{{ route('admin.hojas_dobladas.descartar_subido', $r->id) }}"
                                                title="Descartar archivo subido en storage">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-circle-check text-emerald-500 text-2xl d-block mb-2"></i>
                                    No hay registros de hojas dobladas con los filtros seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($registros->hasPages())
            <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">
                <span class="text-xs text-muted">
                    Página {{ $registros->currentPage() }} de {{ $registros->lastPage() }}
                    ({{ number_format($registros->total()) }} registros)
                </span>
                <div>
                    {{ $registros->links('pagination::bootstrap-4') }}
                </div>
            </div>
        @endif
    </div>

    <!-- Modal para subir PDF editado a storage (staging) -->
    <div class="modal fade" id="modalSubirPdfHd" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
                <div class="modal-header text-white py-3" style="background-color: #034d6d;">
                    <h5 class="modal-title font-weight-bold text-sm m-0">
                        <i class="fa-solid fa-cloud-arrow-up mr-2"></i>Subir PDF Editado
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <form id="formSubirPdfHd">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="small font-weight-bold text-slate-700 mb-1">Expediente:</label>
                            <div id="subirHdNombrePdf"
                                class="font-weight-bold text-dark text-sm bg-light border rounded px-2.5 py-1.5"></div>
                        </div>
                        <div class="form-group mb-3">
                            <label class="small font-weight-bold text-slate-700">Archivo PDF editado:</label>
                            <input type="file" id="inputArchivoPdfHd" name="pdf_file" accept="application/pdf,.pdf" class="d-none">
                            <div id="dropzonePdfHd"
                                 class="border rounded p-4 text-center bg-light"
                                 style="border: 2px dashed #94a3b8 !important; cursor: pointer; transition: all 0.15s ease;">
                                <div id="dropzonePdfHdVacio">
                                    <i class="fa-solid fa-file-arrow-up text-sky-700 mb-2" style="font-size: 2rem;"></i>
                                    <div class="font-weight-bold text-sm text-slate-700">Arrastra y suelta tu PDF aquí</div>
                                    <div class="text-xs text-muted mt-1">o haz clic para seleccionar desde tu equipo (.pdf)</div>
                                </div>
                                <div id="dropzonePdfHdSeleccionado" class="d-none">
                                    <i class="fa-solid fa-file-pdf text-danger mb-1" style="font-size: 1.8rem;"></i>
                                    <div id="dropzonePdfHdNombre" class="font-weight-bold text-sm text-dark text-break"></div>
                                    <div id="dropzonePdfHdTamano" class="text-xs text-muted mt-0.5"></div>
                                    <button type="button" id="btnQuitarPdfDropzone" class="btn btn-xs btn-outline-danger mt-2 font-weight-bold">
                                        <i class="fa-solid fa-xmark mr-1"></i>Quitar archivo
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="form-group mb-0">
                            <label class="small font-weight-bold text-slate-700">Observaciones (opcional):</label>
                            <input type="text" id="inputObsSubirHd" name="observaciones"
                                class="form-control form-control-sm"
                                placeholder="Ej. Se limpiaron bordes negros en págs. 2 y 3">
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2">
                        <button type="button" class="btn btn-sm btn-light border font-weight-bold"
                            data-dismiss="modal">Cancelar</button>
                        <button type="submit" id="btnConfirmarSubirHd" class="btn btn-sm btn-primary font-weight-bold px-4"
                            style="background-color:#034d6d;border-color:#034d6d;">
                            <i class="fa-solid fa-upload mr-1"></i> Subir
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal visor reutilizable -->
    <x-modales.visor-pdf />

    <script>
        $(document).ready(function () {
            let urlSubirActual = null;
            let archivoPdfSeleccionado = null;

            function limpiarDropzonePdf() {
                archivoPdfSeleccionado = null;
                $('#inputArchivoPdfHd').val('');
                $('#dropzonePdfHdVacio').removeClass('d-none');
                $('#dropzonePdfHdSeleccionado').addClass('d-none');
                $('#dropzonePdfHd').css({ backgroundColor: '#f8fafc', borderColor: '#94a3b8' });
            }

            function asignarArchivoDropzone(file) {
                if (!file) return;
                const esPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name || '');
                if (!esPdf) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Solo se permiten archivos PDF',
                        text: 'Por favor arrastra o selecciona un archivo con extensión .pdf.',
                    });
                    return;
                }
                archivoPdfSeleccionado = file;
                const mb = (file.size / 1048576).toFixed(2);
                $('#dropzonePdfHdNombre').text(file.name);
                $('#dropzonePdfHdTamano').text(`${mb} MB`);
                $('#dropzonePdfHdVacio').addClass('d-none');
                $('#dropzonePdfHdSeleccionado').removeClass('d-none');
                $('#dropzonePdfHd').css({ backgroundColor: '#f0fdf4', borderColor: '#10b981' });
            }

            const $dropzone = $('#dropzonePdfHd');
            $dropzone.on('click', function (e) {
                if ($(e.target).closest('#btnQuitarPdfDropzone').length) return;
                document.getElementById('inputArchivoPdfHd')?.click();
            });
            $('#btnQuitarPdfDropzone').on('click', function (e) {
                e.stopPropagation();
                limpiarDropzonePdf();
            });
            $('#inputArchivoPdfHd').on('change', function () {
                if (this.files && this.files.length > 0) {
                    asignarArchivoDropzone(this.files[0]);
                }
            });
            $dropzone.on('dragenter dragover', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).css({ backgroundColor: '#e0f2fe', borderColor: '#0284c7' });
            });
            $dropzone.on('dragleave dragend', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (archivoPdfSeleccionado) {
                    $(this).css({ backgroundColor: '#f0fdf4', borderColor: '#10b981' });
                } else {
                    $(this).css({ backgroundColor: '#f8fafc', borderColor: '#94a3b8' });
                }
            });
            $dropzone.on('drop', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const files = e.originalEvent?.dataTransfer?.files;
                if (files && files.length > 0) {
                    asignarArchivoDropzone(files[0]);
                }
            });

            // 1. Ver PDF (original o versión editada en storage) en el modal reutilizable
            $(document).on('click', '.btn-ver-pdf-hd', function () {
                if (typeof window.abrirModalVisorPdf !== 'function') return;
                const d = this.dataset;
                const esEditado = d.version === 'editado';

                window.abrirModalVisorPdf({
                    titulo: esEditado ? `Vista Previa Editado (Storage) — #${d.id}` : `PDF Original — #${d.id}`,
                    badgeTexto: esEditado ? 'EN STORAGE (POR APLICAR)' : 'ORIGINAL',
                    badgeClase: esEditado ? 'badge badge-info font-weight-bold' : 'badge badge-warning font-weight-bold',
                    footerBg: esEditado ? '#f0f9ff' : '#fffbeb',
                    urlPdf: d.urlPdf,
                    rutaOrigen: esEditado ? '' : (d.rutaOrigen || ''),
                    nombre: d.nombre || ('Registro #' + d.id),
                    col1Titulo: esEditado ? 'Estado en Storage' : 'Inconsistencia',
                    col1Texto: d.comentario || 'Hojas dobladas',
                    col2Titulo: esEditado ? 'Subido por' : 'Capturista',
                    col2Texto: d.capturista || '-',
                    col3Titulo: 'Delegación',
                    col3Texto: d.delegacion || '-',
                });
            });

            // 2. Pre-cachear todos los PDFs de Hojas Dobladas en el servidor (por lotes con progreso en tiempo real)
            $('#btnCachearTodosHd').on('click', async function () {
                const $btn = $(this);
                const estadoSel = $('#filtroEstadoHd').val() || 'pendiente';
                let cancelado = false;

                $btn.prop('disabled', true);
                Swal.fire({
                    title: 'Cacheando PDFs en el servidor',
                    html: `
                    <div class="text-xs text-muted mb-2" id="hdCacheProgTexto">Iniciando cacheo por lotes...</div>
                    <div class="progress" style="height: 16px;">
                        <div id="hdCacheProgBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" style="width: 5%;">0%</div>
                    </div>
                `,
                    allowOutsideClick: false,
                    showConfirmButton: false,
                    showCancelButton: true,
                    cancelButtonText: 'Detener',
                }).then((r) => {
                    if (r.dismiss === Swal.DismissReason.cancel) {
                        cancelado = true;
                    }
                });

                try {
                    let iter = 0;
                    let ultimoRes = null;

                    while (!cancelado && iter < 120) {
                        iter++;
                        const resp = await fetch('{{ route("admin.hojas_dobladas.cachear_todos") }}', {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ estado: estadoSel, lote: 2 }),
                        });

                        const res = await resp.json();
                        if (!resp.ok || !res.ok) {
                            throw new Error(res.mensaje || `Error HTTP ${resp.status}`);
                        }

                        ultimoRes = res;
                        const total = Math.max(1, res.total || 1);
                        const listos = res.cacheados_total || 0;
                        const pct = Math.min(100, Math.round((listos / total) * 100));

                        $('#hdCacheProgTexto').text(res.mensaje || `Cacheando ${listos} de ${total}...`);
                        $('#hdCacheProgBar').css('width', Math.max(5, pct) + '%').text(pct + '%');

                        if (res.terminado || (res.descargados === 0 && res.pendientes_restantes > 0 && res.fallidos > 0)) {
                            break;
                        }
                    }

                    $btn.prop('disabled', false);
                    await Swal.fire({
                        icon: cancelado ? 'info' : 'success',
                        title: cancelado ? 'Cacheo detenido' : 'Caché actualizado',
                        text: ultimoRes ? ultimoRes.mensaje : 'Proceso finalizado.',
                        confirmButtonColor: '#034d6d',
                    });
                    window.location.reload();
                } catch (err) {
                    $btn.prop('disabled', false);
                    Swal.fire({
                        icon: 'error',
                        title: 'Error al cachear',
                        text: err.message || 'No se pudo completar el cacheo.',
                    });
                }
            });

            // 3. Abrir modal de subida a storage
            $(document).on('click', '.btn-abrir-subir-hd', function () {
                urlSubirActual = $(this).data('url-subir');
                $('#subirHdNombrePdf').text(`#${$(this).data('id')} — ${$(this).data('nombre')}`);
                limpiarDropzonePdf();
                $('#inputObsSubirHd').val('');
                $('#modalSubirPdfHd').modal('show');
            });

            // 4. Enviar PDF editado a storage
            $('#formSubirPdfHd').on('submit', function (e) {
                e.preventDefault();
                if (!urlSubirActual) return;
                const fileInput = document.getElementById('inputArchivoPdfHd');
                const archivo = archivoPdfSeleccionado || (fileInput && fileInput.files && fileInput.files[0]);
                if (!archivo) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Selecciona un PDF',
                        text: 'Arrastra un archivo PDF o haz clic en el recuadro para seleccionarlo.',
                    });
                    return;
                }

                const formData = new FormData();
                formData.append('_token', '{{ csrf_token() }}');
                formData.append('pdf_file', archivo);
                formData.append('observaciones', $('#inputObsSubirHd').val() || '');

                const $btn = $('#btnConfirmarSubirHd');
                $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin mr-1"></i> Subiendo...');

                $.ajax({
                    url: urlSubirActual,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function (res) {
                        $btn.prop('disabled', false).html('<i class="fa-solid fa-upload mr-1"></i> Subir a Storage');
                        $('#modalSubirPdfHd').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: 'Subido a Storage',
                            html: `<div class="text-xs text-left">
                            <div class="mb-1">${res.mensaje}</div>
                            <div><strong>Hash nuevo (staging):</strong> <code>${res.meta?.hash_nuevo || '-'}</code></div>
                        </div>`,
                            confirmButtonColor: '#034d6d',
                        }).then(() => window.location.reload());
                    },
                    error: function (xhr) {
                        $btn.prop('disabled', false).html('<i class="fa-solid fa-upload mr-1"></i> Subir a Storage');
                        Swal.fire({
                            icon: 'error',
                            title: 'Error al subir PDF',
                            text: (xhr.responseJSON && (xhr.responseJSON.mensaje || xhr.responseJSON.message)) || 'No se pudo subir el archivo.',
                        });
                    }
                });
            });

            // 5. Aplicar reemplazo individual (staging -> definitivo + actualizar hash en indice_archivos_pdfs)
            $(document).on('click', '.btn-aplicar-hd', function () {
                const id = $(this).data('id');
                const nombre = $(this).data('nombre');
                const urlAplicar = $(this).data('url-aplicar');

                Swal.fire({
                    icon: 'question',
                    title: `¿Aplicar PDF editado #${id}?`,
                    html: `<p class="text-sm mb-2">Expediente: <strong>${nombre}</strong></p>
                       <p class="text-xs text-muted mb-0">Esto reemplazará el archivo definitivo (caché SSD / ruta local / Stellum), actualizará el hash SHA-256 en <code>indice_archivos_pdfs</code> y marcará la inconsistencia como <strong>Resuelta</strong>.</p>`,
                    showCancelButton: true,
                    confirmButtonColor: '#10b981',
                    confirmButtonText: 'Sí, aplicar y actualizar hash',
                    cancelButtonText: 'Cancelar',
                }).then((r) => {
                    if (!r.isConfirmed) return;
                    Swal.fire({ title: 'Aplicando reemplazo...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

                    $.ajax({
                        url: urlAplicar,
                        type: 'POST',
                        data: { _token: '{{ csrf_token() }}', marcar_resuelta: 1 },
                        success: function (res) {
                            Swal.fire({
                                icon: 'success',
                                title: 'PDF aplicado correctamente',
                                html: `<div class="text-left text-xs">
                                <div class="mb-1"><strong>Hash anterior:</strong> <code>${res.hash_anterior || 'N/A'}</code></div>
                                <div class="mb-1"><strong>Hash nuevo:</strong> <code class="text-success">${res.hash_nuevo}</code></div>
                                <div class="mb-1"><strong>Registros actualizados en <code>indice_archivos_pdfs</code>:</strong> ${res.registros_indice_actualizados}</div>
                                <div><strong>Reemplazados:</strong> Caché (${res.reemplazados_cache}), Local/VPN (${res.reemplazados_local}), Stellum (${res.reemplazados_stellum})</div>
                            </div>`,
                                confirmButtonColor: '#034d6d',
                            }).then(() => window.location.reload());
                        },
                        error: function (xhr) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error al aplicar',
                                text: (xhr.responseJSON && xhr.responseJSON.mensaje) || 'No se pudo aplicar el reemplazo.',
                            });
                        }
                    });
                });
            });

            // 6. Aplicar todos los subidos en storage en lote
            $('#btnAplicarTodosHd').on('click', function () {
                Swal.fire({
                    icon: 'warning',
                    title: '¿Aplicar TODOS los PDFs subidos en storage?',
                    text: 'Se reemplazarán los archivos definitivos y se actualizarán sus hashes SHA-256 en indice_archivos_pdfs.',
                    showCancelButton: true,
                    confirmButtonColor: '#10b981',
                    confirmButtonText: 'Sí, aplicar todos',
                    cancelButtonText: 'Cancelar',
                }).then((r) => {
                    if (!r.isConfirmed) return;
                    Swal.fire({ title: 'Aplicando lote...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

                    $.ajax({
                        url: '{{ route("admin.hojas_dobladas.aplicar_todos") }}',
                        type: 'POST',
                        data: { _token: '{{ csrf_token() }}', marcar_resuelta: 1 },
                        success: function (res) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Lote aplicado',
                                text: res.mensaje,
                                confirmButtonColor: '#034d6d',
                            }).then(() => window.location.reload());
                        },
                        error: function (xhr) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error al aplicar lote',
                                text: (xhr.responseJSON && xhr.responseJSON.mensaje) || 'Ocurrió un error.',
                            });
                        }
                    });
                });
            });

            // 7. Descartar archivo subido en storage
            $(document).on('click', '.btn-descartar-hd', function () {
                const nombre = $(this).data('nombre');
                const urlDescartar = $(this).data('url-descartar');

                Swal.fire({
                    icon: 'warning',
                    title: '¿Descartar archivo subido?',
                    text: `Se eliminará la copia en storage de "${nombre}" sin modificar el archivo original.`,
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    confirmButtonText: 'Sí, descartar',
                    cancelButtonText: 'Cancelar',
                }).then((r) => {
                    if (!r.isConfirmed) return;
                    $.ajax({
                        url: urlDescartar,
                        type: 'DELETE',
                        data: { _token: '{{ csrf_token() }}' },
                        success: () => window.location.reload(),
                        error: () => Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo descartar el archivo.' })
                    });
                });
            });
        });
    </script>
@endsection