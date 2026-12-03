@extends('layouts.crud')

@section('titulo', 'Revisión de Inconsistencias')
@section('crud_modulo', 'Supervisión Documental')
@section('crud_titulo', 'Revisión de Inconsistencias (Catálogo R01–R09)')
@section('crud_subtitulo', 'Gestiona los documentos marcados con inconsistencia por los capturistas y da seguimiento a su acción correctiva.')

@section('contenido')
    <!-- Pestañas por tipo documental (Solo Sellos activo temporalmente) -->
    <div class="d-flex flex-wrap mb-3" style="gap: 8px;">
        @foreach(['sellos' => 'Sellos' /* , 'registros' => 'Registros', 'notarias' => 'Notarías', 'catastro' => 'Catastro' */] as $k => $lbl)
            <a href="{{ route('admin.inconsistencias.index', ['tipo' => $k]) }}"
               class="btn btn-sm {{ $tipo === $k ? 'btn-primary' : 'btn-light border' }}"
               style="{{ $tipo === $k ? 'background-color:#034d6d;border-color:#034d6d;' : '' }}">
                {{ $lbl }}
                <span class="badge {{ ($contadores[$k] ?? 0) > 0 ? 'badge-warning' : 'badge-light' }} ml-1">{{ $contadores[$k] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <!-- Filtros -->
    <form method="GET" action="{{ route('admin.inconsistencias.index') }}" class="card border-0 shadow-sm mb-3">
        <input type="hidden" name="tipo" value="{{ $tipo }}">
        <div class="card-body py-2.5 d-flex flex-wrap align-items-end" style="gap: 10px;">
            <div>
                <label class="text-xs font-weight-bold mb-1 d-block">Código</label>
                <select name="codigo" class="form-control form-control-sm">
                    <option value="">Todos (R01–R09)</option>
                    @foreach($catalogo as $c)
                        <option value="{{ $c->codigo }}" {{ $codigo === $c->codigo ? 'selected' : '' }}>
                            {{ $c->codigo }} — {{ $c->motivo_rechazo }}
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
            <button type="submit" class="btn btn-primary btn-sm" style="background-color:#034d6d;border-color:#034d6d;">
                <i class="fa-solid fa-filter mr-1"></i> Filtrar
            </button>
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
                                <span class="badge badge-warning font-weight-bold mr-1">{{ $r->inconsistencia_codigo ?: 'N/A' }}</span>
                                <span class="text-xs font-weight-bold text-slate-800">{{ $r->motivo_rechazo ?: $r->detalles }}</span>
                                @if($r->inconsistencia_comentario)
                                    <div class="text-xs text-muted mt-0.5">Nota: {{ $r->inconsistencia_comentario }}</div>
                                @endif
                            </td>
                            <td class="text-xs text-sky-800 font-weight-bold">{{ $r->accion_correctiva ?: '-' }}</td>
                            <td class="text-xs">
                                <div class="font-weight-bold">{{ $r->archivo_original }}</div>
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

    <!-- Modal Visor de PDF (conectado a VPN Directo del Navbar o Caché SSD / Servidor) -->
    <div class="modal fade" id="modalVerPdfInconsistencia" tabindex="-1" role="dialog" aria-hidden="true" style="z-index: 1060;">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document" style="max-width: 96%;">
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header py-2 px-3 bg-dark text-white align-items-center">
                    <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                        <i class="fa-solid fa-file-pdf text-danger"></i>
                        <h6 class="modal-title font-weight-bold mb-0" style="font-size: 0.9rem;">
                            Visor de PDF — Inconsistencia
                        </h6>
                        <span id="badgeIncPdfCodigo" class="badge badge-warning font-weight-bold">N/A</span>
                        <span id="badgeIncPdfOrigen" class="badge badge-secondary">Cargando...</span>
                    </div>
                    <button type="button" class="close text-white ml-2" data-dismiss="modal" aria-label="Cerrar" style="opacity: 0.9;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body p-0 bg-secondary position-relative" style="height: 74vh;">
                    <div id="spinnerIncPdf" class="position-absolute w-100 h-100 d-flex flex-column align-items-center justify-content-center text-white" style="inset: 0; background: rgba(15, 23, 42, 0.72); z-index: 5; display: none !important;">
                        <i class="fa-solid fa-spinner fa-spin fa-2x mb-2"></i>
                        <span class="text-sm font-weight-bold" id="lblIncPdfCargando">Cargando PDF...</span>
                    </div>
                    <iframe id="iframePdfInconsistencia" src="" style="width: 100%; height: 100%; border: 0; background: #525659;"></iframe>
                </div>
                <div class="px-3 py-2 border-top" style="background: #fffbeb;">
                    <div class="text-center pb-2 mb-2 border-bottom">
                        <div class="text-xs text-uppercase text-muted font-weight-bold">Nombre del PDF</div>
                        <div id="lblIncPdfNombre" class="font-mono font-weight-bold text-slate-900 text-break" style="font-size: 1rem;">-</div>
                    </div>
                    <div class="row align-items-center text-xs">
                        <div class="col-md-5 mb-2 mb-md-0">
                            <div class="font-weight-bold text-uppercase text-muted mb-1">
                                <i class="fa-solid fa-triangle-exclamation text-amber-600 mr-1"></i>Motivo / Nota
                            </div>
                            <div id="lblIncPdfMotivo" class="font-weight-bold text-slate-800">-</div>
                            <div id="lblIncPdfComentario" class="text-muted mt-0.5"></div>
                        </div>
                        <div class="col-md-4 mb-2 mb-md-0 text-md-center">
                            <div class="font-weight-bold text-uppercase text-muted">Acción Correctiva</div>
                            <div id="lblIncPdfAccion" class="font-weight-bold text-sky-800">-</div>
                        </div>
                        <div class="col-md-3 text-md-right">
                            <div class="font-weight-bold text-uppercase text-muted">Capturista / Fecha</div>
                            <div id="lblIncPdfCapturista" class="font-weight-bold text-slate-800">-</div>
                            <div id="lblIncPdfFecha" class="text-muted"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('pos-script')
    <script>
        (function () {
            let blobUrlActual = null;
            const iframe = document.getElementById('iframePdfInconsistencia');
            const spinner = document.getElementById('spinnerIncPdf');
            const lblCargando = document.getElementById('lblIncPdfCargando');
            const badgeOrigen = document.getElementById('badgeIncPdfOrigen');

            function mostrarSpinner(visible, texto = 'Cargando PDF...') {
                if (!spinner) return;
                if (lblCargando) lblCargando.textContent = texto;
                spinner.style.setProperty('display', visible ? 'flex' : 'none', 'important');
            }

            function liberarBlob() {
                if (blobUrlActual) {
                    try { URL.revokeObjectURL(blobUrlActual); } catch (_) {}
                    blobUrlActual = null;
                }
            }

            iframe?.addEventListener('load', () => {
                if (iframe.getAttribute('src')) {
                    mostrarSpinner(false);
                }
            });

            document.querySelectorAll('.btn-ver-pdf-inconsistencia').forEach(btn => {
                btn.addEventListener('click', async function () {
                    const urlServidor = this.dataset.urlPdf || '';
                    const rutaOrigen = this.dataset.rutaOrigen || '';
                    const nombre = this.dataset.nombre || '-';
                    const codigo = this.dataset.codigo || 'N/A';
                    const motivo = this.dataset.motivo || '-';
                    const comentario = this.dataset.comentario || '';
                    const accion = this.dataset.accion || '-';
                    const capturista = this.dataset.capturista || '-';
                    const fecha = this.dataset.fecha || '';

                    liberarBlob();
                    if (iframe) iframe.src = '';

                    document.getElementById('badgeIncPdfCodigo').textContent = codigo;
                    document.getElementById('lblIncPdfNombre').textContent = nombre;
                    document.getElementById('lblIncPdfMotivo').textContent = motivo;
                    document.getElementById('lblIncPdfComentario').textContent = comentario ? ('Nota: ' + comentario) : '';
                    document.getElementById('lblIncPdfAccion').textContent = accion;
                    document.getElementById('lblIncPdfCapturista').textContent = capturista;
                    document.getElementById('lblIncPdfFecha').textContent = fecha;

                    if (badgeOrigen) {
                        badgeOrigen.className = 'badge badge-secondary';
                        badgeOrigen.textContent = 'Cargando...';
                    }

                    mostrarSpinner(true, 'Buscando PDF...');
                    $('#modalVerPdfInconsistencia').modal('show');

                    // 1. Si el usuario tiene VPN Directo conectado en el Navbar, leer directo desde la VPN
                    if (window.VpnDirectoGlobal && typeof window.VpnDirectoGlobal.estaConectado === 'function' && window.VpnDirectoGlobal.estaConectado() && rutaOrigen) {
                        try {
                            mostrarSpinner(true, 'Leyendo PDF desde VPN Directo...');
                            const blob = await window.VpnDirectoGlobal.leerPdf(rutaOrigen);
                            if (blob && blob.size > 100) {
                                blobUrlActual = URL.createObjectURL(blob);
                                if (badgeOrigen) {
                                    badgeOrigen.className = 'badge badge-success';
                                    badgeOrigen.textContent = 'VPN Directo ✓';
                                }
                                iframe.src = blobUrlActual;
                                return;
                            }
                        } catch (_) {}
                    }

                    // 2. Fallback automático: servir desde Caché SSD / Servidor (o Stellum si no está cacheado)
                    if (badgeOrigen) {
                        badgeOrigen.className = 'badge badge-info';
                        badgeOrigen.textContent = 'Caché SSD / Servidor';
                    }
                    mostrarSpinner(true, 'Cargando desde Caché SSD / Servidor...');
                    iframe.src = urlServidor;
                });
            });

            $('#modalVerPdfInconsistencia').on('hidden.bs.modal', function () {
                liberarBlob();
                if (iframe) iframe.src = '';
                mostrarSpinner(false);
            });
        })();
    </script>
@endsection
