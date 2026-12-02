@extends('layouts.crud')

@section('titulo', 'Gestión de Muestreo de Calidad')
@section('crud_modulo', 'Control de Calidad y Muestreo')
@section('crud_titulo', 'Gestión de Muestreos por Fecha y Turno (Sellos)')
@section('crud_subtitulo', 'Genera y supervisa los muestreos sobre lo trabajado en auditoria_sellos aplicando la regla oficial (95% Confianza / 4% Error — Muestra de 591 PDFs).')

@section('contenido')
    @php
        $usrMuestreo = auth()->user();
        $soloConsultaMuestreo = $usrMuestreo && $usrMuestreo->hasRole('Estadísticas') && !$usrMuestreo->hasAnyRole(['superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']);
    @endphp
    @if(session('success'))
        <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger shadow-sm">{{ session('error') }}</div>
    @endif

    <!-- 1. MUESTREOS POR HACER (Turnos trabajados en auditoria_sellos pendientes de generar muestreo) -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <i class="fa-solid fa-hourglass-half text-amber-600 mr-2"></i>
                <span class="font-weight-bold">Muestreos Por Hacer </span>
            </div>
            <span class="badge badge-warning">{{ count($muestreosPorHacer) }} pendientes de generar</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 text-sm align-middle">
                <thead class="bg-slate-50 text-slate-600 text-xs uppercase">
                    <tr>
                        <th class="px-3">Fecha Laboral</th>
                        <th>Turno</th>
                        <th class="text-center">Universo Capturado</th>
                        <th style="min-width: 250px;">Regla de Muestreo</th>
                        <th class="text-center">Muestra / Límite Error</th>
                        <th class="text-right px-3">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($muestreosPorHacer as $idx => $item)
                        @php
                            $p95 = $item['preview_reglas']['confianza_95_e4'];
                            $esDiaEnCurso = ($item['fecha_laboral'] >= date('Y-m-d'));
                        @endphp
                        <tr>
                            <td class="px-3 font-weight-bold text-slate-800">
                                <i class="fa-regular fa-calendar mr-1 text-sky-700"></i>
                                {{ \Carbon\Carbon::parse($item['fecha_laboral'])->format('d/m/Y') }}
                            </td>
                            <td>
                                <span class="badge badge-info px-2 py-1">{{ $item['turno'] }}</span>
                            </td>
                            <td class="text-center">
                                <span class="font-weight-bold text-slate-800">{{ number_format($item['universo']) }}</span> PDFs
                                <div class="text-xs text-muted">
                                    <span class="text-emerald-600">Val: {{ number_format($item['validados']) }}</span> ·
                                    <span class="text-sky-600">Ren: {{ number_format($item['renombrados']) }}</span>
                                </div>
                            </td>
                            <td>
                                <form method="POST" action="{{ route('admin.muestreo.generar') }}"
                                    id="formGenerarMuestreo_{{ $idx }}" class="m-0">
                                    @csrf
                                    <input type="hidden" name="fecha_laboral" value="{{ $item['fecha_laboral'] }}">
                                    <input type="hidden" name="turno" value="{{ $item['turno'] }}">
                                    <input type="hidden" name="regla" value="confianza_95_e4">
                                    <span class="badge badge-info px-2.5 py-1.5">95% Confianza / 4% Error (Muestra 591)</span>
                                </form>
                            </td>
                            <td class="text-center" id="previewMetricas_{{ $idx }}">
                                <span class="badge badge-primary px-2 py-1">Muestra: {{ number_format($p95['muestra']) }}</span>
                                <span class="badge badge-danger px-2 py-1">Máx. Error:
                                    {{ number_format($p95['errores_permitidos']) }}</span>
                            </td>
                            <td class="text-right px-3">
                                @if($soloConsultaMuestreo)
                                    <span class="badge badge-light border text-muted">Solo consulta</span>
                                @elseif($esDiaEnCurso)
                                    <button type="button" class="btn btn-sm btn-secondary font-weight-bold" disabled
                                        title="Solo se pueden generar muestreos de días anteriores al día de hoy">
                                        <i class="fa-solid fa-lock mr-1"></i> Disponible mañana
                                    </button>
                                @else
                                    <button type="submit" form="formGenerarMuestreo_{{ $idx }}"
                                        class="btn btn-sm btn-success font-weight-bold shadow-sm">
                                        <i class="fa-solid fa-wand-magic-sparkles mr-1"></i> Generar Muestreo
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                No hay turnos pendientes de generar muestreo en este momento.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- 2. MUESTREOS GENERADOS (EN PROCESO Y HECHOS) -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <i class="fa-solid fa-vial-circle-check text-emerald-600 mr-2"></i>
                <span class="font-weight-bold">Muestreos Generados (En Proceso y Hechos)</span>
            </div>
            <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                @if($muestreosGenerados->isNotEmpty())
                    <a href="{{ route('admin.muestreo.excel_todos') }}"
                        class="btn btn-sm btn-success font-weight-bold shadow-sm">
                        <i class="fa-solid fa-file-excel mr-1"></i> Descargar Excel General (Todos los lotes)
                    </a>
                @endif

            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 text-sm align-middle">
                <thead class="bg-slate-50 text-slate-600 text-xs uppercase">
                    <tr>
                        <th class="px-3">ID</th>
                        <th>Fecha Laboral / Turno</th>
                        <th>Regla Aplicada</th>
                        <th class="text-center">Universo</th>
                        <th class="text-center">Progreso Muestra</th>
                        <th class="text-center">Errores (Renombres)</th>
                        <th class="text-center">Dictamen / Estado</th>
                        <th class="text-right px-3">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($muestreosGenerados as $m)
                        @php
                            $pct = $m->muestra > 0 ? round(($m->revisados / $m->muestra) * 100) : 0;
                            $etiquetaRegla = match ($m->regla) {
                                'confianza_95_e4' => '95% Confianza / 4% Error (591)',
                                'porcentaje_30' => '30% Muestra (20% Error)',
                                'porcentaje_50' => '50% Muestra (10% Error)',
                                default => '96% Confianza (5% Error)',
                            };
                            $badgeEstado = match ($m->estado) {
                                'aprobado' => 'badge-success',
                                'rechazado' => 'badge-danger',
                                default => 'badge-warning',
                            };
                        @endphp
                        <tr>
                            <td class="px-3 font-weight-bold font-mono text-primary">{{ $m->folio }}</td>
                            <td>
                                <div class="font-weight-bold text-slate-800">
                                    {{ \Carbon\Carbon::parse($m->fecha_laboral)->format('d/m/Y') }}
                                </div>
                                <span class="badge badge-light border text-xs">{{ $m->turno }}</span>
                            </td>
                            <td><span class="badge badge-info">{{ $etiquetaRegla }}</span></td>
                            <td class="text-center font-weight-bold">{{ number_format($m->universo) }}</td>
                            <td style="min-width: 170px;">
                                <div class="progress" style="height: 8px;">
                                    <div class="progress-bar bg-emerald-600" style="width: {{ $pct }}%"></div>
                                </div>
                                <div class="text-xs text-muted mt-1 text-center">
                                    <strong>{{ number_format($m->revisados) }}</strong> / {{ number_format($m->muestra) }}
                                    ({{ $pct }}%)
                                </div>
                            </td>
                            <td class="text-center">
                                <span
                                    class="badge {{ $m->errores_detectados > $m->errores_permitidos ? 'badge-danger' : ($m->errores_detectados > 0 ? 'badge-warning' : 'badge-light border') }} px-2 py-1">
                                    {{ number_format($m->errores_detectados) }} / {{ number_format($m->errores_permitidos) }}
                                </span>
                            </td>
                            <td class="text-center">
                                <span
                                    class="badge {{ $badgeEstado }} px-2 py-1 uppercase">{{ str_replace('_', ' ', $m->estado) }}</span>
                            </td>
                            <td class="text-right px-3 text-nowrap">
                                <a href="{{ route('admin.muestreo.excel', $m->id) }}"
                                    class="btn btn-xs btn-outline-success font-weight-bold mr-1"
                                    title="Descargar Excel del lote {{ $m->folio }}">
                                    <i class="fa-solid fa-file-excel"></i> Excel
                                </a>
                                <button type="button" class="btn btn-xs btn-outline-info btn-ver-detalle-muestreo"
                                    data-url="{{ route('admin.muestreo.detalle', $m->id) }}">
                                    <i class="fa-solid fa-eye"></i> Detalle
                                </button>
                                @if(!$soloConsultaMuestreo)
                                    <form method="POST" action="{{ route('admin.muestreo.destroy', $m->id) }}" class="d-inline"
                                        onsubmit="return confirm('¿Eliminar el muestreo {{ $m->folio }} para poder regenerarlo?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-xs btn-outline-danger ml-1">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">
                                Aún no se ha generado ningún muestreo. Presiona <strong>Generar Muestreo</strong> en un turno
                                disponible arriba.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Detalle de Archivos del Muestreo -->
    <div class="modal fade" id="modalDetalleMuestreo" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document" style="max-width: 95%;">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title font-weight-bold" id="lblTituloDetalleMuestreo">Detalle del Muestreo</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="px-3 py-2 bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between"
                    style="gap: 8px;">
                    <div class="d-flex flex-wrap align-items-center" style="gap: 6px;">
                        <select id="filtroAccionDetalleMuestreo" class="form-control form-control-sm" style="width: auto;">
                            <option value="">Todas las acciones</option>
                            <option value="error">Solo Errores</option>
                            <option value="observacion">Solo Observaciones</option>
                            <option value="validado">Solo Validados</option>
                            <option value="pendiente">Pendientes</option>
                        </select>
                        <input type="text" id="buscarDetalleMuestreo" class="form-control form-control-sm"
                            style="min-width: 240px;" placeholder="Buscar archivo, ruta o persona...">
                    </div>
                    <span class="text-xs text-muted" id="lblConteoDetalleMuestreo"></span>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive" style="max-height: 65vh;">
                        <table class="table table-sm table-striped mb-0 text-xs">
                            <thead class="bg-slate-100">
                                <tr>
                                    <th class="px-3">#</th>
                                    <th>Nombre Capturado (Capturista)</th>
                                    <th class="text-center">PDF</th>
                                    <th>Motivo / Detalle Muestreo</th>
                                    <th>Acción Muestreo</th>
                                    <th>Capturista</th>
                                    <th>Validador / Calidad</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDetalleMuestreo"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Visor de PDF con Nombre y Detalle de Dictamen / Rechazo -->
    <div class="modal fade" id="modalVerPdfMuestreo" tabindex="-1" role="dialog" aria-hidden="true" style="z-index: 1060;">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document" style="max-width: 96%;">
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header py-2 px-3 bg-dark text-white align-items-center">
                    <div class="d-flex align-items-center" style="gap: 8px;">
                        <i class="fa-solid fa-file-pdf text-danger"></i>
                        <h6 class="modal-title font-weight-bold mb-0" style="font-size: 0.9rem;">
                            Visor de PDF — Muestreo
                        </h6>
                        <span id="badgePdfModalAccion" class="badge badge-secondary">PENDIENTE</span>
                    </div>
                    <div class="d-flex align-items-center ml-2" style="gap: 8px;">
                        <a href="#" id="lnkPdfModalNuevaPestana" target="_blank" rel="noopener"
                            class="btn btn-xs btn-outline-light text-nowrap" title="Abrir PDF en otra pestaña">
                            <i class="fa-solid fa-up-right-from-square mr-1"></i>Nueva pestaña
                        </a>
                        <button type="button" class="close text-white ml-1" data-dismiss="modal" aria-label="Cerrar" style="opacity: 0.9;">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                </div>
                <div class="modal-body p-0 bg-secondary position-relative" style="height: 74vh;">
                    <iframe id="iframePdfModalMuestreo" src="" style="width: 100%; height: 100%; border: 0; background: #525659;"></iframe>
                </div>
                <div class="px-3 py-2 border-top" id="boxPdfModalDetalle" style="background: #f8fafc;">
                    <div class="text-center pb-2 mb-2 border-bottom">
                        <div class="text-xs text-uppercase text-muted font-weight-bold">Nombre del PDF</div>
                        <div id="lblPdfModalNombre" class="font-mono font-weight-bold text-slate-900 text-break" style="font-size: 1rem;">
                            Nombre del PDF
                        </div>
                        <div id="rowPdfModalOriginal" class="text-xs text-muted mt-1" style="display: none;">
                            Original: <span class="font-mono" id="lblPdfModalOriginal">-</span>
                        </div>
                    </div>
                    <div class="row align-items-center text-xs">
                        <div class="col-md-6 mb-2 mb-md-0">
                            <div class="font-weight-bold text-uppercase text-muted mb-1">
                                <i class="fa-solid fa-circle-info mr-1"></i>Motivo / Detalle del Dictamen
                            </div>
                            <div id="lblPdfModalMotivo" class="text-sm font-weight-bold text-slate-800" style="white-space: pre-wrap;">—</div>
                        </div>
                        <div class="col-md-3 mb-2 mb-md-0 text-md-center">
                            <div class="font-weight-bold text-uppercase text-muted">Capturista</div>
                            <div id="lblPdfModalCapturista" class="font-weight-bold text-slate-800">-</div>
                        </div>
                        <div class="col-md-3 text-md-right">
                            <div class="font-weight-bold text-uppercase text-muted">Validador / Calidad</div>
                            <div id="lblPdfModalValidador" class="font-weight-bold text-slate-800">-</div>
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
            let archivosDetalleActual = [];
            const tbody = document.getElementById('tbodyDetalleMuestreo');
            const titulo = document.getElementById('lblTituloDetalleMuestreo');
            const filtroAccion = document.getElementById('filtroAccionDetalleMuestreo');
            const inputBuscar = document.getElementById('buscarDetalleMuestreo');
            const lblConteo = document.getElementById('lblConteoDetalleMuestreo');

            function escaparHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function renderTablaDetalle() {
                const filtro = filtroAccion ? filtroAccion.value : '';
                const q = (inputBuscar ? inputBuscar.value : '').trim().toLowerCase();

                const filtrados = archivosDetalleActual.filter(a => {
                    if (filtro === 'error' && !(a.es_correcto === false || a.accion_muestreo === 'rechazado' || a.accion_muestreo === 'renombrado')) {
                        return false;
                    }
                    if (filtro === 'observacion' && a.accion_muestreo !== 'observacion') {
                        return false;
                    }
                    if (filtro === 'validado' && a.accion_muestreo !== 'validado') {
                        return false;
                    }
                    if (filtro === 'pendiente' && a.estado === 'completado') {
                        return false;
                    }
                    if (q !== '') {
                        const haystack = [
                            a.archivo_capturado,
                            a.archivo_original,
                            a.ruta_origen,
                            a.detalles,
                            a.capturista ? a.capturista.name : '',
                            a.revisor_calidad ? a.revisor_calidad.name : '',
                        ].join(' ').toLowerCase();
                        if (!haystack.includes(q)) {
                            return false;
                        }
                    }
                    return true;
                });

                if (lblConteo) {
                    lblConteo.textContent = `Mostrando ${filtrados.length} de ${archivosDetalleActual.length} archivos`;
                }

                if (filtrados.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="8" class="text-center py-3 text-muted">Sin resultados para el filtro seleccionado.</td></tr>';
                    return;
                }

                tbody.innerHTML = filtrados.map((a, i) => {
                    let badgeAcc = '<span class="badge badge-secondary">PENDIENTE</span>';
                    if (a.accion_muestreo === 'validado') {
                        badgeAcc = '<span class="badge badge-success">✅ VALIDADO</span>';
                    } else if (a.accion_muestreo === 'observacion') {
                        badgeAcc = '<span class="badge badge-warning">📝 OBSERVACIÓN</span>';
                    } else if (a.accion_muestreo === 'rechazado') {
                        badgeAcc = '<span class="badge badge-danger">❌ RECHAZADO (ERROR)</span>';
                    } else if (a.accion_muestreo === 'renombrado') {
                        badgeAcc = '<span class="badge badge-danger">RENOMBRADO (ERROR)</span>';
                    }

                    const detalleTxt = escaparHtml(a.detalles || a.archivo_muestreo || '—');
                    const urlPdf = a.url_pdf || '';
                    const pdfCelda = urlPdf
                        ? `<button type="button"
                                       class="btn btn-xs btn-outline-danger text-nowrap btn-abrir-pdf-muestreo"
                                       data-archivo-id="${a.id}"
                                       title="Ver PDF con nombre y detalle del dictamen">
                                       <i class="fa-solid fa-file-pdf mr-1"></i>Ver PDF
                                   </button>`
                        : '<span class="text-muted">—</span>';

                    return `<tr>
                                    <td class="px-3">${i + 1}</td>
                                    <td class="font-mono font-weight-bold">${escaparHtml(a.archivo_capturado || '-')}</td>
                                    <td class="text-center">${pdfCelda}</td>
                                    <td class="${a.es_correcto === false ? 'text-danger font-weight-bold' : ''}">${detalleTxt}</td>
                                    <td>${badgeAcc}</td>
                                    <td>${escaparHtml(a.capturista ? a.capturista.name : '-')}</td>
                                    <td>${escaparHtml(a.revisor_calidad ? a.revisor_calidad.name : 'Libre')}</td>
                                    <td>${escaparHtml(a.estado)}</td>
                                </tr>`;
                }).join('');
            }

            function abrirModalPdfMuestreo(archivo) {
                if (!archivo || !archivo.url_pdf) return;

                const lblNombre = document.getElementById('lblPdfModalNombre');
                const badgeAcc = document.getElementById('badgePdfModalAccion');
                const lnkNueva = document.getElementById('lnkPdfModalNuevaPestana');
                const boxDetalle = document.getElementById('boxPdfModalDetalle');
                const lblMotivo = document.getElementById('lblPdfModalMotivo');
                const lblCap = document.getElementById('lblPdfModalCapturista');
                const lblVal = document.getElementById('lblPdfModalValidador');
                const rowOrig = document.getElementById('rowPdfModalOriginal');
                const lblOrig = document.getElementById('lblPdfModalOriginal');
                const iframe = document.getElementById('iframePdfModalMuestreo');

                const nombreCap = archivo.archivo_capturado || archivo.archivo_original || ('Archivo #' + archivo.id);
                const nombreOrig = archivo.archivo_original || '';

                if (lblNombre) lblNombre.textContent = nombreCap;
                if (lnkNueva) lnkNueva.href = archivo.url_pdf;
                if (lblCap) lblCap.textContent = archivo.capturista ? archivo.capturista.name : '-';
                if (lblVal) lblVal.textContent = archivo.revisor_calidad ? archivo.revisor_calidad.name : 'Sin asignar';

                if (rowOrig && lblOrig) {
                    if (nombreOrig && nombreOrig !== nombreCap) {
                        lblOrig.textContent = nombreOrig;
                        rowOrig.style.display = 'block';
                    } else {
                        rowOrig.style.display = 'none';
                    }
                }

                let badgeCls = 'badge badge-secondary';
                let badgeTxt = 'PENDIENTE';
                let bgDetalle = '#f8fafc';
                let motivoCls = 'text-sm font-weight-bold text-slate-800';

                if (archivo.accion_muestreo === 'validado') {
                    badgeCls = 'badge badge-success';
                    badgeTxt = '✅ VALIDADO';
                    bgDetalle = '#f0fdf4';
                    motivoCls = 'text-sm font-weight-bold text-success';
                } else if (archivo.accion_muestreo === 'observacion') {
                    badgeCls = 'badge badge-warning';
                    badgeTxt = '📝 OBSERVACIÓN';
                    bgDetalle = '#fefce8';
                    motivoCls = 'text-sm font-weight-bold text-amber-800';
                } else if (archivo.accion_muestreo === 'rechazado' || archivo.es_correcto === false) {
                    badgeCls = 'badge badge-danger';
                    badgeTxt = archivo.accion_muestreo === 'renombrado' ? 'RENOMBRADO (ERROR)' : '❌ RECHAZADO (ERROR)';
                    bgDetalle = '#fef2f2';
                    motivoCls = 'text-sm font-weight-bold text-danger';
                }

                if (badgeAcc) {
                    badgeAcc.className = badgeCls;
                    badgeAcc.textContent = badgeTxt;
                }
                if (boxDetalle) boxDetalle.style.background = bgDetalle;
                if (lblMotivo) {
                    lblMotivo.className = motivoCls;
                    const txtDet = (archivo.detalles || archivo.archivo_muestreo || '').trim();
                    lblMotivo.textContent = txtDet !== ''
                        ? txtDet
                        : (archivo.estado === 'completado' ? 'Sin observaciones registradas.' : 'Pendiente de validación en muestreo.');
                }

                if (iframe) {
                    iframe.src = archivo.url_pdf;
                }

                $('#modalVerPdfMuestreo').modal('show');
            }

            tbody?.addEventListener('click', function (e) {
                const btn = e.target.closest('.btn-abrir-pdf-muestreo');
                if (!btn) return;
                const id = Number(btn.dataset.archivoId || 0);
                const archivo = archivosDetalleActual.find(item => Number(item.id) === id);
                if (archivo) {
                    abrirModalPdfMuestreo(archivo);
                }
            });

            $('#modalVerPdfMuestreo').on('hidden.bs.modal', function () {
                const iframe = document.getElementById('iframePdfModalMuestreo');
                if (iframe) iframe.src = '';
                if ($('#modalDetalleMuestreo').hasClass('show')) {
                    $('body').addClass('modal-open');
                }
            });

            filtroAccion?.addEventListener('change', renderTablaDetalle);
            inputBuscar?.addEventListener('input', renderTablaDetalle);

            document.querySelectorAll('.btn-ver-detalle-muestreo').forEach(btn => {
                btn.addEventListener('click', async function () {
                    archivosDetalleActual = [];
                    if (filtroAccion) filtroAccion.value = '';
                    if (inputBuscar) inputBuscar.value = '';
                    if (lblConteo) lblConteo.textContent = '';
                    tbody.innerHTML = '<tr><td colspan="8" class="text-center py-3">Cargando...</td></tr>';
                    $('#modalDetalleMuestreo').modal('show');
                    try {
                        const res = await fetch(this.dataset.url);
                        const data = await res.json();
                        if (!data.ok) throw new Error('Error al cargar detalle');
                        titulo.textContent = `Detalle Muestreo ${data.control.folio || ('#' + data.control.id)} — ${data.control.fecha_laboral} (${data.control.turno})`;
                        archivosDetalleActual = data.archivos || [];
                        renderTablaDetalle();
                    } catch (e) {
                        tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-3">${escaparHtml(e.message)}</td></tr>`;
                    }
                });
            });
        })();
    </script>
@endsection