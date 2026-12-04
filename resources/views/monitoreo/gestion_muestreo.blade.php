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
                                @if(!empty($item['muestreos_generados']))
                                    <div class="mt-1">
                                        <span class="badge badge-light border text-xs text-slate-600">
                                            {{ $item['muestreos_generados'] }} generado(s)
                                        </span>
                                    </div>
                                @endif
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
                                        class="btn btn-sm {{ !empty($item['muestreos_generados']) ? 'btn-primary' : 'btn-success' }} font-weight-bold shadow-sm">
                                        <i class="fa-solid fa-wand-magic-sparkles mr-1"></i>
                                        {{ !empty($item['muestreos_generados']) ? 'Generar Otro Muestreo' : 'Generar Muestreo' }}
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
                        <select id="filtroCapturistaDetalleMuestreo" class="form-control form-control-sm" style="width: auto; max-width: 260px;">
                            <option value="">Todos los capturistas</option>
                        </select>
                        <select id="filtroAccionDetalleMuestreo" class="form-control form-control-sm" style="width: auto;">
                            <option value="">Todas las acciones</option>
                            <option value="error">Solo Errores</option>
                            <option value="observacion">Solo Observaciones</option>
                            <option value="validado">Solo Validados</option>
                            <option value="pendiente">Pendientes</option>
                        </select>
                        <input type="text" id="buscarDetalleMuestreo" class="form-control form-control-sm"
                            style="min-width: 220px;" placeholder="Buscar archivo, ruta o persona...">
                        <label class="mb-0 d-inline-flex align-items-center px-2 py-1 rounded border bg-white text-xs font-weight-bold text-slate-700" style="cursor: pointer; gap: 5px;">
                            <input type="checkbox" id="chkMostrarValidadorSuperior" style="cursor: pointer;">
                            <span>Mostrar usuario validador superior</span>
                        </label>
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
                                    <th class="text-center text-nowrap">Validación Error</th>
                                    <th id="thValidadorSuperiorDetalle" class="d-none text-nowrap">Validador Superior</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDetalleMuestreo"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Comentario al Validar Error de Muestreo -->
    <div id="modalComentarioValidacionError"
        style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(15, 23, 42, 0.65); align-items: center; justify-content: center; padding: 1rem;">
        <div class="bg-white rounded shadow-lg" style="width: 100%; max-width: 480px; overflow: hidden;">
            <div class="px-4 py-3 border-bottom d-flex align-items-center justify-content-between" id="headerComentarioValidacionError">
                <h6 class="mb-0 font-weight-bold" id="tituloComentarioValidacionError">Confirmar validación</h6>
                <button type="button" class="close" id="btnCerrarComentarioValidacionError" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="p-4">
                <div class="small text-muted mb-2" id="subtituloComentarioValidacionError"></div>
                <div class="form-group mb-0">
                    <label for="txtComentarioValidacionError" class="small font-weight-bold text-dark">
                        ¿Deseas dejar un comentario? <span class="text-muted font-weight-normal">(opcional)</span>
                    </label>
                    <textarea id="txtComentarioValidacionError" class="form-control form-control-sm" rows="3" maxlength="1000"
                        placeholder="Escribe un comentario o deja vacío para guardar sin comentario..."></textarea>
                </div>
            </div>
            <div class="px-4 py-3 bg-light border-top d-flex justify-content-end" style="gap: 8px;">
                <button type="button" class="btn btn-sm btn-outline-secondary font-weight-bold" id="btnCancelarComentarioValidacionError">
                    Cancelar
                </button>
                <button type="button" class="btn btn-sm btn-primary font-weight-bold" id="btnGuardarComentarioValidacionError">
                    <i class="fa-solid fa-check mr-1"></i> Guardar
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Ver Comentario de Validación de Error -->
    <div id="modalVerComentarioValidacionError"
        style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(15, 23, 42, 0.65); align-items: center; justify-content: center; padding: 1rem;">
        <div class="bg-white rounded shadow-lg" style="width: 100%; max-width: 480px; overflow: hidden;">
            <div class="px-4 py-3 border-bottom d-flex align-items-center justify-content-between">
                <h6 class="mb-0 font-weight-bold" id="tituloVerComentarioValidacionError">
                    <i class="fa-regular fa-comment-dots mr-1 text-info"></i> Comentario de validación
                </h6>
                <button type="button" class="close" id="btnCerrarVerComentarioX" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="p-4">
                <div class="small text-muted mb-2" id="subtituloVerComentarioValidacionError"></div>
                <div id="textoVerComentarioValidacionError" class="bg-light border rounded p-3 text-dark small"
                    style="white-space: pre-wrap; word-break: break-word; max-height: 50vh; overflow-y: auto;"></div>
            </div>
            <div class="px-4 py-3 bg-light border-top d-flex justify-content-end">
                <button type="button" class="btn btn-sm btn-secondary font-weight-bold" id="btnCerrarVerComentario">
                    Cerrar
                </button>
            </div>
        </div>
    </div>

    <x-modales.visor-pdf />
@endsection

@section('pos-script')
    @php
        $puedeOmitirMuestreo = auth()->user() && auth()->user()->hasAnyRole(['Validador - IREC', 'Calidad', 'superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']);
    @endphp
    <script>
        (function () {
            const PUEDE_OMITIR_MUESTREO = @json((bool) $puedeOmitirMuestreo);
            const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
            let urlDetalleActual = null;
            let archivosDetalleActual = [];
            const tbody = document.getElementById('tbodyDetalleMuestreo');
            const titulo = document.getElementById('lblTituloDetalleMuestreo');
            const filtroCapturista = document.getElementById('filtroCapturistaDetalleMuestreo');
            const filtroAccion = document.getElementById('filtroAccionDetalleMuestreo');
            const inputBuscar = document.getElementById('buscarDetalleMuestreo');
            const chkMostrarValSup = document.getElementById('chkMostrarValidadorSuperior');
            const thValSup = document.getElementById('thValidadorSuperiorDetalle');
            const lblConteo = document.getElementById('lblConteoDetalleMuestreo');

            function escaparHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function poblarFiltroCapturistas() {
                if (!filtroCapturista) return;
                const conteos = new Map();
                archivosDetalleActual.forEach(a => {
                    const nombre = (a.capturista && a.capturista.name) ? String(a.capturista.name).trim() : '';
                    if (!nombre) return;
                    conteos.set(nombre, (conteos.get(nombre) || 0) + 1);
                });
                const nombres = Array.from(conteos.keys()).sort((a, b) => a.localeCompare(b, 'es'));
                filtroCapturista.innerHTML = '<option value="">Todos los capturistas</option>' +
                    nombres.map(n => `<option value="${escaparHtml(n)}">${escaparHtml(n)} (${conteos.get(n)})</option>`).join('');
            }

            function renderTablaDetalle() {
                const capturistaSel = filtroCapturista ? filtroCapturista.value : '';
                const filtro = filtroAccion ? filtroAccion.value : '';
                const q = (inputBuscar ? inputBuscar.value : '').trim().toLowerCase();

                const filtrados = archivosDetalleActual.filter(a => {
                    if (capturistaSel !== '') {
                        const nombreCap = (a.capturista && a.capturista.name) ? String(a.capturista.name).trim() : '';
                        if (nombreCap !== capturistaSel) {
                            return false;
                        }
                    }
                    if ((filtro === 'rechazado' || filtro === 'error') && !(a.es_correcto === false || a.accion_muestreo === 'rechazado' || a.accion_muestreo === 'renombrado')) {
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

                const mostrarValSup = !!(chkMostrarValSup && chkMostrarValSup.checked);
                if (thValSup) {
                    thValSup.classList.toggle('d-none', !mostrarValSup);
                }
                const totalCols = mostrarValSup ? 10 : 9;

                if (filtrados.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="${totalCols}" class="text-center py-3 text-muted">Sin resultados para el filtro seleccionado.</td></tr>`;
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
                    const btnOmitirHtml = PUEDE_OMITIR_MUESTREO
                        ? `<button type="button"
                                       class="btn btn-xs btn-outline-warning text-dark font-weight-bold text-nowrap btn-omitir-archivo-muestreo"
                                       data-archivo-id="${a.id}"
                                       data-nombre="${escaparHtml(a.archivo_capturado || a.archivo_original || ('#' + a.id))}"
                                       title="Omitir este PDF del muestreo y reemplazarlo por otro">
                                       <i class="fa-solid fa-forward-step mr-1"></i>Omitir
                                   </button>`
                        : '';
                    const pdfCelda = urlPdf
                        ? `<div class="d-inline-flex align-items-center" style="gap: 4px;">
                               <button type="button"
                                       class="btn btn-xs btn-outline-danger text-nowrap btn-abrir-pdf-muestreo"
                                       data-archivo-id="${a.id}"
                                       title="Ver PDF con nombre y detalle del dictamen">
                                       <i class="fa-solid fa-file-pdf mr-1"></i>Ver PDF
                               </button>
                               ${btnOmitirHtml}
                           </div>`
                        : (btnOmitirHtml || '<span class="text-muted">—</span>');

                    const esErrorRow = (a.es_correcto === false || a.accion_muestreo === 'rechazado' || a.accion_muestreo === 'renombrado');
                    let validacionErrorCelda = '<span class="text-muted">—</span>';
                    if (esErrorRow) {
                        const esValido = a.error_valido === true || a.error_valido === 1;
                        const esErroneo = a.error_valido === false || a.error_valido === 0;
                        const tieneComentario = !!(a.comentario_error_valido && String(a.comentario_error_valido).trim() !== '');
                        const btnVerComHtml = tieneComentario
                            ? `<button type="button"
                                       class="btn btn-xs btn-outline-info btn-ver-comentario-error"
                                       data-archivo-id="${a.id}"
                                       title="Ver comentario"
                                       style="padding: 2px 6px; line-height: 1.2;">
                                   <i class="fa-solid fa-eye"></i>
                               </button>`
                            : '';
                        if (PUEDE_OMITIR_MUESTREO) {
                            validacionErrorCelda = `
                                <div class="d-inline-flex align-items-center justify-content-center text-nowrap" style="gap: 6px;">
                                    <label class="mb-0 d-inline-flex align-items-center px-1.5 py-0.5 rounded border ${esValido ? 'bg-emerald-50 border-emerald-400 text-success font-weight-bold' : 'bg-white border-slate-200 text-slate-600'}" style="cursor: pointer; gap: 4px;" title="Error válido (true)">
                                        <input type="checkbox" class="chk-validar-error-muestreo" data-archivo-id="${a.id}" data-valor="1" ${esValido ? 'checked' : ''} style="cursor: pointer;">
                                        <span>Válido</span>
                                    </label>
                                    <label class="mb-0 d-inline-flex align-items-center px-1.5 py-0.5 rounded border ${esErroneo ? 'bg-red-50 border-red-400 text-danger font-weight-bold' : 'bg-white border-slate-200 text-slate-600'}" style="cursor: pointer; gap: 4px;" title="Error erróneo (false)">
                                        <input type="checkbox" class="chk-validar-error-muestreo" data-archivo-id="${a.id}" data-valor="0" ${esErroneo ? 'checked' : ''} style="cursor: pointer;">
                                        <span>Erróneo</span>
                                    </label>
                                    ${btnVerComHtml}
                                </div>`;
                        } else {
                            const badgeVal = esValido
                                ? '<span class="badge badge-success">Válido</span>'
                                : (esErroneo ? '<span class="badge badge-danger">Erróneo</span>' : '<span class="badge badge-light border text-muted">Sin revisar</span>');
                            validacionErrorCelda = `<div class="d-inline-flex align-items-center justify-content-center text-nowrap" style="gap: 6px;">${badgeVal}${btnVerComHtml}</div>`;
                        }
                    }

                    const valSupNombre = a.validador_superior && a.validador_superior.name
                        ? escaparHtml(a.validador_superior.name)
                        : '<span class="text-muted">—</span>';
                    const colValSup = mostrarValSup ? `<td class="text-nowrap">${valSupNombre}</td>` : '';

                    return `<tr>
                                    <td class="px-3">${i + 1}</td>
                                    <td class="font-mono font-weight-bold">${escaparHtml(a.archivo_capturado || '-')}</td>
                                    <td class="text-center">${pdfCelda}</td>
                                    <td class="${a.es_correcto === false ? 'text-danger font-weight-bold' : ''}">${detalleTxt}</td>
                                    <td>${badgeAcc}</td>
                                    <td>${escaparHtml(a.capturista ? a.capturista.name : '-')}</td>
                                    <td>${escaparHtml(a.revisor_calidad ? a.revisor_calidad.name : 'Libre')}</td>
                                    <td>${escaparHtml(a.estado)}</td>
                                    <td class="text-center">${validacionErrorCelda}</td>
                                    ${colValSup}
                                </tr>`;
                }).join('');
            }

            function abrirModalPdfMuestreo(archivo) {
                if (!archivo || !archivo.url_pdf || typeof window.abrirModalVisorPdf !== 'function') return;

                const nombreCap = archivo.archivo_capturado || archivo.archivo_original || ('Archivo #' + archivo.id);
                const nombreOrig = archivo.archivo_original || '';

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

                const txtDet = (archivo.detalles || archivo.archivo_muestreo || '').trim();
                const motivoFinal = txtDet !== ''
                    ? txtDet
                    : (archivo.estado === 'completado' ? 'Sin observaciones registradas.' : 'Pendiente de validación en muestreo.');

                window.abrirModalVisorPdf({
                    titulo: 'Visor de PDF — Muestreo',
                    badgeTexto: badgeTxt,
                    badgeClase: badgeCls,
                    footerBg: bgDetalle,
                    urlPdf: archivo.url_pdf,
                    rutaOrigen: archivo.ruta_origen || '',
                    nombre: nombreCap,
                    nombreOriginal: nombreOrig,
                    col1Titulo: 'Motivo / Detalle del Dictamen',
                    col1Texto: motivoFinal,
                    col1Clase: motivoCls,
                    col2Titulo: 'Capturista',
                    col2Texto: archivo.capturista ? archivo.capturista.name : '-',
                    col3Titulo: 'Validador / Calidad',
                    col3Texto: archivo.revisor_calidad ? archivo.revisor_calidad.name : 'Sin asignar',
                    modalPadreId: 'modalDetalleMuestreo',
                });
            }

            async function recargarDetalleActual() {
                if (!urlDetalleActual) return;
                try {
                    const res = await fetch(urlDetalleActual, { credentials: 'same-origin' });
                    const data = await res.json();
                    if (!data.ok) return;
                    titulo.textContent = `Detalle Muestreo ${data.control.folio || ('#' + data.control.id)} — ${data.control.fecha_laboral} (${data.control.turno})`;
                    archivosDetalleActual = data.archivos || [];
                    poblarFiltroCapturistas();
                    renderTablaDetalle();
                } catch (_) {}
            }

            tbody?.addEventListener('click', async function (e) {
                const btnVerCom = e.target.closest('.btn-ver-comentario-error');
                if (btnVerCom) {
                    const id = Number(btnVerCom.dataset.archivoId || 0);
                    const archivo = archivosDetalleActual.find(item => Number(item.id) === id);
                    if (archivo) {
                        abrirModalVerComentarioError(archivo);
                    }
                    return;
                }

                const btnPdf = e.target.closest('.btn-abrir-pdf-muestreo');
                if (btnPdf) {
                    const id = Number(btnPdf.dataset.archivoId || 0);
                    const archivo = archivosDetalleActual.find(item => Number(item.id) === id);
                    if (archivo) {
                        abrirModalPdfMuestreo(archivo);
                    }
                    return;
                }

                const btnOmitir = e.target.closest('.btn-omitir-archivo-muestreo');
                if (btnOmitir) {
                    const id = Number(btnOmitir.dataset.archivoId || 0);
                    const nombre = btnOmitir.dataset.nombre || ('#' + id);
                    if (!id) return;

                    let confirmado = false;
                    if (typeof Swal !== 'undefined') {
                        const r = await Swal.fire({
                            icon: 'question',
                            title: '¿Omitir este PDF del muestreo?',
                            html: `<p class="text-sm mb-1">Expediente: <strong>${escaparHtml(nombre)}</strong></p>
                                   <p class="text-xs text-muted mb-0">Se descartará del muestreo y se reemplazará automáticamente por otro PDF que no haya estado en el muestreo.</p>`,
                            showCancelButton: true,
                            confirmButtonColor: '#f59e0b',
                            confirmButtonText: 'Sí, omitir y reemplazar',
                            cancelButtonText: 'Cancelar',
                        });
                        confirmado = r.isConfirmed;
                    } else {
                        confirmado = confirm(`¿Omitir "${nombre}" del muestreo y reemplazarlo por otro PDF?`);
                    }
                    if (!confirmado) return;

                    btnOmitir.disabled = true;
                    btnOmitir.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
                    try {
                        const resp = await fetch(`{{ url('/validador-muestreo') }}/${id}/omitir`, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': CSRF_TOKEN,
                            },
                            body: JSON.stringify({}),
                        });
                        const data = await resp.json();
                        if (!resp.ok || !data.ok) {
                            throw new Error(data.mensaje || 'No se pudo omitir el archivo.');
                        }
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                toast: true,
                                position: 'top-end',
                                icon: 'success',
                                title: data.mensaje || 'PDF omitido y reemplazado.',
                                showConfirmButton: false,
                                timer: 2600,
                            });
                        }
                        await recargarDetalleActual();
                    } catch (err) {
                        btnOmitir.disabled = false;
                        btnOmitir.innerHTML = '<i class="fa-solid fa-forward-step mr-1"></i>Omitir';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Error', text: err.message || 'No se pudo omitir el PDF.' });
                        } else {
                            alert('Error: ' + (err.message || err));
                        }
                    }
                }
            });

            const modalVerComErr = document.getElementById('modalVerComentarioValidacionError');
            const tituloVerComErr = document.getElementById('tituloVerComentarioValidacionError');
            const subtituloVerComErr = document.getElementById('subtituloVerComentarioValidacionError');
            const textoVerComErr = document.getElementById('textoVerComentarioValidacionError');
            const btnCerrarVerCom = document.getElementById('btnCerrarVerComentario');
            const btnCerrarVerComX = document.getElementById('btnCerrarVerComentarioX');

            function cerrarModalVerComentarioError() {
                if (modalVerComErr) modalVerComErr.style.display = 'none';
            }
            btnCerrarVerCom?.addEventListener('click', cerrarModalVerComentarioError);
            btnCerrarVerComX?.addEventListener('click', cerrarModalVerComentarioError);
            modalVerComErr?.addEventListener('click', (ev) => {
                if (ev.target === modalVerComErr) cerrarModalVerComentarioError();
            });

            function abrirModalVerComentarioError(item) {
                if (!modalVerComErr || !item) return;
                const esValido = item.error_valido === true || item.error_valido === 1;
                const esErroneo = item.error_valido === false || item.error_valido === 0;
                const badgeHtml = esValido
                    ? '<span class="badge badge-success ml-1">Válido</span>'
                    : (esErroneo ? '<span class="badge badge-danger ml-1">Erróneo</span>' : '');
                if (tituloVerComErr) {
                    tituloVerComErr.innerHTML = `<i class="fa-regular fa-comment-dots mr-1 text-info"></i> Comentario de validación ${badgeHtml}`;
                }
                if (subtituloVerComErr) {
                    subtituloVerComErr.textContent = `Archivo: ${item.archivo_capturado || item.archivo_original || ('#' + item.id)}`;
                }
                if (textoVerComErr) {
                    textoVerComErr.textContent = item.comentario_error_valido || '';
                }
                const modalPadre = document.getElementById('modalDetalleMuestreo') || document.body;
                if (modalVerComErr.parentNode !== modalPadre) {
                    modalPadre.appendChild(modalVerComErr);
                }
                modalVerComErr.style.display = 'flex';
            }

            const modalComErr = document.getElementById('modalComentarioValidacionError');
            const tituloComErr = document.getElementById('tituloComentarioValidacionError');
            const subtituloComErr = document.getElementById('subtituloComentarioValidacionError');
            const txtComErr = document.getElementById('txtComentarioValidacionError');
            const btnGuardarComErr = document.getElementById('btnGuardarComentarioValidacionError');
            const btnCancelarComErr = document.getElementById('btnCancelarComentarioValidacionError');
            const btnCerrarComErr = document.getElementById('btnCerrarComentarioValidacionError');
            modalComErr?.addEventListener('focusin', (ev) => ev.stopPropagation());

            function pedirComentarioValidacionError(item, nuevoValor) {
                return new Promise((resolve) => {
                    if (!modalComErr || !txtComErr || !btnGuardarComErr) {
                        resolve({ confirmado: true, comentario: '' });
                        return;
                    }
                    const etiqueta = nuevoValor ? 'Válido' : 'Erróneo';
                    const badgeCls = nuevoValor ? 'badge-success' : 'badge-danger';
                    if (tituloComErr) {
                        tituloComErr.innerHTML = `Marcar error como <span class="badge ${badgeCls} ml-1">${etiqueta}</span>`;
                    }
                    if (subtituloComErr) {
                        subtituloComErr.textContent = `Archivo: ${item ? (item.archivo_capturado || item.archivo_original || ('#' + item.id)) : ''}`;
                    }
                    txtComErr.value = (item && item.comentario_error_valido) ? String(item.comentario_error_valido) : '';
                    const modalPadre = document.getElementById('modalDetalleMuestreo') || document.body;
                    if (modalComErr.parentNode !== modalPadre) {
                        modalPadre.appendChild(modalComErr);
                    }
                    modalComErr.style.display = 'flex';
                    setTimeout(() => txtComErr.focus(), 40);

                    const limpiar = () => {
                        modalComErr.style.display = 'none';
                        btnGuardarComErr.removeEventListener('click', onGuardar);
                        btnCancelarComErr?.removeEventListener('click', onCancelar);
                        btnCerrarComErr?.removeEventListener('click', onCancelar);
                        modalComErr.removeEventListener('click', onBackdrop);
                    };
                    const onGuardar = () => {
                        const com = txtComErr.value.trim();
                        limpiar();
                        resolve({ confirmado: true, comentario: com });
                    };
                    const onCancelar = () => {
                        limpiar();
                        resolve({ confirmado: false, comentario: null });
                    };
                    const onBackdrop = (ev) => {
                        if (ev.target === modalComErr) onCancelar();
                    };

                    btnGuardarComErr.addEventListener('click', onGuardar);
                    btnCancelarComErr?.addEventListener('click', onCancelar);
                    btnCerrarComErr?.addEventListener('click', onCancelar);
                    modalComErr.addEventListener('click', onBackdrop);
                });
            }

            tbody?.addEventListener('change', async function (e) {
                const chk = e.target.closest('.chk-validar-error-muestreo');
                if (!chk) return;

                const id = Number(chk.dataset.archivoId || 0);
                if (!id) return;

                const item = archivosDetalleActual.find(x => Number(x.id) === id) || null;
                const nuevoValor = chk.checked ? (chk.dataset.valor === '1') : null;
                let comentarioEnviar = null;

                // Si se marcó como Válido o Erróneo, abrir ventana para dejar comentario opcional
                if (nuevoValor !== null) {
                    const resModal = await pedirComentarioValidacionError(item, nuevoValor);
                    if (!resModal.confirmado) {
                        chk.checked = !chk.checked;
                        return;
                    }
                    comentarioEnviar = resModal.comentario !== '' ? resModal.comentario : null;
                }

                const td = chk.closest('td');
                const checks = td ? Array.from(td.querySelectorAll('.chk-validar-error-muestreo')) : [chk];
                checks.forEach(c => { c.disabled = true; });

                try {
                    const resp = await fetch(`{{ url('/admin/muestreo/archivo') }}/${id}/validar-error`, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': CSRF_TOKEN,
                        },
                        body: JSON.stringify({
                            error_valido: nuevoValor,
                            comentario_error_valido: comentarioEnviar,
                        }),
                    });
                    const data = await resp.json();
                    if (!resp.ok || !data.ok) {
                        throw new Error(data.mensaje || 'No se pudo guardar la validación.');
                    }
                    if (item) {
                        item.error_valido = data.error_valido;
                        item.comentario_error_valido = data.comentario_error_valido ?? null;
                        item.error_valido_por = data.error_valido_por ?? null;
                        item.validador_superior = data.validador_superior ?? null;
                    }
                    renderTablaDetalle();
                } catch (err) {
                    checks.forEach(c => { c.disabled = false; });
                    chk.checked = !chk.checked;
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'error', title: 'Error', text: err.message || 'No se pudo guardar.' });
                    } else {
                        alert(err.message || 'No se pudo guardar.');
                    }
                }
            });

            filtroCapturista?.addEventListener('change', renderTablaDetalle);
            filtroAccion?.addEventListener('change', renderTablaDetalle);
            inputBuscar?.addEventListener('input', renderTablaDetalle);
            chkMostrarValSup?.addEventListener('change', renderTablaDetalle);

            document.querySelectorAll('.btn-ver-detalle-muestreo').forEach(btn => {
                btn.addEventListener('click', async function () {
                    urlDetalleActual = this.dataset.url;
                    archivosDetalleActual = [];
                    if (filtroCapturista) filtroCapturista.innerHTML = '<option value="">Todos los capturistas</option>';
                    if (filtroAccion) filtroAccion.value = '';
                    if (inputBuscar) inputBuscar.value = '';
                    if (lblConteo) lblConteo.textContent = '';
                    tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3">Cargando...</td></tr>';
                    $('#modalDetalleMuestreo').modal('show');
                    try {
                        const res = await fetch(this.dataset.url);
                        const data = await res.json();
                        if (!data.ok) throw new Error('Error al cargar detalle');
                        titulo.textContent = `Detalle Muestreo ${data.control.folio || ('#' + data.control.id)} — ${data.control.fecha_laboral} (${data.control.turno})`;
                        archivosDetalleActual = data.archivos || [];
                        poblarFiltroCapturistas();
                        renderTablaDetalle();
                    } catch (e) {
                        tbody.innerHTML = `<tr><td colspan="9" class="text-center text-danger py-3">${escaparHtml(e.message)}</td></tr>`;
                    }
                });
            });
        })();
    </script>
@endsection