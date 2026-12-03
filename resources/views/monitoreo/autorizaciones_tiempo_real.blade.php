@extends('layouts.app')
@section('titulo', 'Centro de Autorizaciones en Tiempo Real')

<style>
    .kpi-card-auth {
        border-radius: 12px;
        padding: 16px 20px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
        border-left: 4px solid #034d6d;
    }
    .badge-pendiente { background-color: #fef3c7 !important; color: #92400e !important; border: 1px solid #fde68a !important; }
    .badge-autorizada { background-color: #d1fae5 !important; color: #065f46 !important; border: 1px solid #a7f3d0 !important; }
    .badge-rechazada { background-color: #fee2e2 !important; color: #991b1b !important; border: 1px solid #fecaca !important; }
    .table-auth th {
        background-color: #034d6d;
        color: #ffffff;
        font-weight: 600;
        font-size: 0.82rem;
        vertical-align: middle;
    }
    .table-auth td {
        font-size: 0.84rem;
        vertical-align: middle;
    }
    .fila-pendiente {
        background-color: #fffbeb !important;
    }
</style>

@section('contenido')
    <!-- Encabezado y Filtros -->
    <div class="card mb-3">
        <div class="card-body py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                <div>
                    <h1 class="h5 font-weight-bold m-0" style="color: #034d6d;">
                        <i class="fa-solid fa-shield-halved mr-2"></i>CENTRO DE AUTORIZACIONES EN TIEMPO REAL
                    </h1>
                    <p class="text-xs text-muted m-0 mt-1">
                        Autorice o rechace al instante las solicitudes enviadas por los capturistas (Inconsistencias, Movimientos, Liberación de Lotes).
                    </p>
                </div>
                <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                    <a href="{{ route('admin.autorizaciones.historial') }}"
                       class="btn btn-sm btn-outline-secondary font-weight-bold">
                        <i class="fa-solid fa-clock-rotate-left mr-1"></i> Ver Historial Realizadas
                    </a>
                    <span class="px-3 py-1 rounded-full text-xs font-weight-bold bg-emerald-50 text-emerald-700 border border-emerald-200 d-inline-flex align-items-center">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 mr-2 animate-pulse"></span>Canal WebSocket: autorizaciones-captura
                    </span>
                </div>
            </div>

            <div class="row align-items-end">
                <div class="col-sm-6 col-md-3 mb-2">
                    <label class="small font-weight-bold mb-1">Estado de la Petición:</label>
                    <select id="filtroEstadoPeticion" class="form-control form-control-sm">
                        <option value="">Todas las peticiones</option>
                        <option value="pendiente" selected>Pendientes por Resolver</option>
                        <option value="autorizada">Autorizadas</option>
                        <option value="rechazada">Rechazadas</option>
                    </select>
                </div>
                <div class="col-sm-6 col-md-3 mb-2">
                    <label class="small font-weight-bold mb-1">Tipo de Solicitud:</label>
                    <select id="filtroTipoPeticion" class="form-control form-control-sm">
                        <option value="">Todos los tipos</option>
                        <option value="Cambio de delegación">Cambio de delegación</option>
                        <option value="Posponer PDF">Posponer / Skipear PDF</option>
                        <option value="Eliminar PDF">Eliminar PDF duplicado</option>
                        <option value="Inconsistencia">Inconsistencia de PDF</option>
                        <option value="Mover a Sellos">Mover a Sellos</option>
                        <option value="Liberar Lote">Liberar Lote</option>
                    </select>
                </div>
                <div class="col-sm-6 col-md-3 mb-2">
                    <button type="button" id="btnRefrescarPeticiones" class="btn btn-sm btn-primary font-weight-bold px-4" style="background-color:#034d6d;border-color:#034d6d;">
                        <i class="fa-solid fa-rotate mr-1"></i> Actualizar Ahora
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabla de Peticiones -->
    <div class="card border-0 shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="fa-solid fa-bell-concierge mr-2 text-sky-700"></i>Bandeja de Solicitudes de Capturistas</span>
            <span class="badge badge-info" id="badgeTotalPeticiones">Cargando...</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-auth mb-0">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 55px;">#ID</th>
                            <th>Capturista / Turno</th>
                            <th>Tipo de Petición</th>
                            <th>Archivo / Lote / Ruta</th>
                            <th class="text-center">PDF</th>
                            <th>Motivo / Observación</th>
                            <th class="text-center">Integridad PDF</th>
                            <th class="text-center">Estado</th>
                            <th class="text-center">Solicitado</th>
                            <th class="text-center" style="width: 210px;">Resolución en Tiempo Real</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyPeticiones">
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">
                                <i class="fa-solid fa-spinner fa-spin mr-2"></i> Cargando bandeja de autorizaciones...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <x-modales.visor-pdf />

<script>
$(document).ready(function() {
    let peticionesActualesMap = {};

    function cargarPeticiones() {
        const estado = $('#filtroEstadoPeticion').val();
        const tipo_peticion = $('#filtroTipoPeticion').val();

        $.ajax({
            url: "{{ route('admin.autorizaciones.listar') }}",
            type: "POST",
            data: {
                _token: "{{ csrf_token() }}",
                estado: estado,
                tipo_peticion: tipo_peticion
            },
            success: function(res) {
                const lista = res.peticiones || [];
                const kpis = res.kpis || { pendientes: 0, autorizadas: 0, rechazadas: 0, total: 0 };

                $('#badgeTotalPeticiones').text(`${lista.length} solicitudes mostradas`);

                // Actualizar contador en el navbar superior
                const navCounter = document.getElementById('navbarAuthPendientesCount');
                if (navCounter) {
                    navCounter.textContent = kpis.pendientes;
                    navCounter.style.display = kpis.pendientes > 0 ? 'inline-block' : 'none';
                }

                peticionesActualesMap = {};
                lista.forEach(item => { peticionesActualesMap[item.id] = item; });

                if (lista.length === 0) {
                    $('#tbodyPeticiones').html(`
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-circle-check text-emerald-500 text-2xl d-block mb-2"></i>
                                No hay peticiones ${estado ? 'con estado "' + estado + '"' : ''} en este momento.
                            </td>
                        </tr>
                    `);
                    return;
                }

                let html = '';
                lista.forEach(p => {
                    const esPendiente = p.estado === 'pendiente';
                    let badgeEstado = `<span class="badge badge-pendiente px-2.5 py-1 rounded"><i class="fa-solid fa-clock mr-1"></i>PENDIENTE</span>`;
                    if (p.estado === 'autorizada') {
                        badgeEstado = `<span class="badge badge-autorizada px-2.5 py-1 rounded"><i class="fa-solid fa-check-circle mr-1"></i>AUTORIZADA</span>`;
                    } else if (p.estado === 'rechazada') {
                        badgeEstado = `<span class="badge badge-rechazada px-2.5 py-1 rounded"><i class="fa-solid fa-times-circle mr-1"></i>RECHAZADA</span>`;
                    }

                    const badgeDanado = p.archivo_danado
                        ? `<span class="badge bg-red-100 text-red-800 border border-red-300">DAÑADO</span>`
                        : `<span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200">OK (${p.paginas || 0} págs)</span>`;

                    let botonesAccion = '';
                    if (esPendiente) {
                        botonesAccion = `
                            <div class="d-flex justify-content-center" style="gap: 6px;">
                                <button type="button" class="btn btn-sm btn-success font-weight-bold btn-resolver-peticion"
                                        data-id="${p.id}" data-decision="autorizada" data-capturista="${p.capturista}">
                                    <i class="fa-solid fa-check mr-1"></i> Autorizar
                                </button>
                                <button type="button" class="btn btn-sm btn-danger font-weight-bold btn-resolver-peticion"
                                        data-id="${p.id}" data-decision="rechazada" data-capturista="${p.capturista}">
                                    <i class="fa-solid fa-xmark mr-1"></i> Rechazar
                                </button>
                            </div>
                        `;
                    } else {
                        botonesAccion = `
                            <div class="text-xs text-muted">
                                <div><strong>Por:</strong> ${p.supervisor || 'Supervisor'}</div>
                                <div>${p.resuelto_en || ''}</div>
                                ${p.comentario_resolucion ? `<div class="text-slate-700 italic">"${p.comentario_resolucion}"</div>` : ''}
                            </div>
                        `;
                    }

                    html += `
                        <tr class="${esPendiente ? 'fila-pendiente' : ''}">
                            <td class="text-center font-weight-bold text-slate-700">#${p.id}</td>
                            <td>
                                <div class="font-weight-bold text-dark">${p.capturista}</div>
                                <span class="badge badge-light border text-xs">${p.turno}</span>
                            </td>
                            <td>
                                <span class="font-weight-bold text-sky-800">${p.tipo_peticion}</span>
                                <div class="text-xs text-muted">${p.accion_solicitada || ''}</div>
                            </td>
                            <td>
                                <div class="font-weight-bold text-dark">${p.archivo_nombre}</div>
                                <div class="text-xs text-muted">Lote: <strong>${p.lote}</strong> (${p.disco})</div>
                                ${p.ruta_origen ? `<div class="text-xs font-mono text-slate-500" style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${p.ruta_origen}">${p.ruta_origen}</div>` : ''}
                            </td>
                            <td class="text-center text-nowrap">
                                <button type="button"
                                        class="btn btn-xs btn-outline-danger font-weight-bold btn-ver-pdf-autorizacion"
                                        data-id="${p.id}"
                                        title="Ver PDF en modal (VPN Directo o Caché SSD)">
                                    <i class="fa-solid fa-file-pdf mr-1"></i>Ver PDF
                                </button>
                            </td>
                            <td class="small">${p.motivo}</td>
                            <td class="text-center">${badgeDanado}</td>
                            <td class="text-center">${badgeEstado}</td>
                            <td class="text-center small text-muted">${p.creado_en}</td>
                            <td class="text-center">${botonesAccion}</td>
                        </tr>
                    `;
                });

                $('#tbodyPeticiones').html(html);
            }
        });
    }

    $(document).on('click', '.btn-ver-pdf-autorizacion', function() {
        const id = $(this).data('id');
        const p = peticionesActualesMap[id];
        if (!p || typeof window.abrirModalVisorPdf !== 'function') return;

        let badgeClase = 'badge badge-warning font-weight-bold';
        let badgeTexto = 'PENDIENTE';
        let footerBg = '#fffbeb';
        if (p.estado === 'autorizada') {
            badgeClase = 'badge badge-success font-weight-bold';
            badgeTexto = 'AUTORIZADA';
            footerBg = '#f0fdf4';
        } else if (p.estado === 'rechazada') {
            badgeClase = 'badge badge-danger font-weight-bold';
            badgeTexto = 'RECHAZADA';
            footerBg = '#fef2f2';
        }

        window.abrirModalVisorPdf({
            titulo: `Visor de PDF — Autorización #${p.id}`,
            badgeTexto,
            badgeClase,
            footerBg,
            urlPdf: p.url_pdf,
            rutaOrigen: p.ruta_origen || '',
            nombre: p.archivo_nombre || p.lote || ('Petición #' + p.id),
            col1Titulo: 'Tipo / Motivo de Solicitud',
            col1Texto: `${p.tipo_peticion || 'Autorización'}: ${p.motivo || '—'}`,
            col1Subtexto: p.accion_solicitada || '',
            col2Titulo: 'Capturista / Turno',
            col2Texto: p.capturista || '-',
            col2Subtexto: p.turno ? ('Turno: ' + p.turno) : '',
            col3Titulo: 'Solicitado / Páginas',
            col3Texto: p.creado_en || '-',
            col3Subtexto: `${p.paginas || 0} pág(s)`,
        });
    });

    const PERSONAL_IREC_AUTORIZACION = [
        'Jonatan Christopher Soriano Arévalo',
        'Isaac Eduardo Jiménez Gómez',
        'Rosa Ileana Constantino Durán',
        'Pedro Barragán Gordillo',
    ];

    $(document).on('click', '.btn-resolver-peticion', function() {
        const id = $(this).data('id');
        const decision = $(this).data('decision');
        const capturista = $(this).data('capturista');

        const esAutorizar = decision === 'autorizada';
        const opcionesHtml = PERSONAL_IREC_AUTORIZACION
            .map(nombre => `<option value="${nombre}">${nombre} (Editor)</option>`)
            .join('');

        const swalConfig = esAutorizar
            ? {
                title: `¿Autorizar petición #${id}?`,
                html: `
                    <p class="text-sm text-muted mb-3">Capturista: <strong>${capturista}</strong></p>
                    <div class="text-left mb-3">
                        <label for="swalAutorizoIrec" class="small font-weight-bold d-block mb-1">Personal del IREC que autorizó (opcional):</label>
                        <select id="swalAutorizoIrec" class="form-control form-control-sm">
                            <option value="">-- Ninguno / Dejar vacío --</option>
                            ${opcionesHtml}
                        </select>
                    </div>
                    <div class="text-left">
                        <label for="swalComentarioAuth" class="small font-weight-bold d-block mb-1">Observación adicional (opcional):</label>
                        <input type="text" id="swalComentarioAuth" class="form-control form-control-sm" placeholder="Comentario u observación opcional...">
                    </div>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                confirmButtonText: 'Sí, Autorizar Ahora',
                cancelButtonText: 'Cancelar',
                preConfirm: () => {
                    const autorizo = (document.getElementById('swalAutorizoIrec')?.value || '').trim();
                    const nota = (document.getElementById('swalComentarioAuth')?.value || '').trim();
                    if (autorizo) {
                        return nota ? `Autorizó: ${autorizo} | ${nota}` : `Autorizó: ${autorizo}`;
                    }
                    return nota;
                }
            }
            : {
                title: `¿Rechazar petición #${id}?`,
                text: `Capturista: ${capturista}`,
                input: 'text',
                inputPlaceholder: 'Comentario u observación opcional...',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                confirmButtonText: 'Sí, Rechazar',
                cancelButtonText: 'Cancelar'
            };

        Swal.fire(swalConfig).then((result) => {
            if (result.isConfirmed) {
                const baseResolverUrl = "{{ url('/admin/autorizaciones') }}";
                $.ajax({
                    url: `${baseResolverUrl}/${id}/resolver`,
                    type: 'POST',
                    data: {
                        _token: "{{ csrf_token() }}",
                        decision: decision,
                        comentario: result.value || ''
                    },
                    success: function(res) {
                        cargarPeticiones();
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'success',
                            title: res.mensaje,
                            showConfirmButton: false,
                            timer: 2500
                        });
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.mensaje) || 'No se pudo resolver la petición.';
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'error',
                            title: msg,
                            showConfirmButton: false,
                            timer: 3000
                        });
                    }
                });
            }
        });
    });

    $('#btnRefrescarPeticiones').click(cargarPeticiones);
    $('#filtroEstadoPeticion, #filtroTipoPeticion').change(cargarPeticiones);

    // Suscripción en tiempo real mediante WebSockets
    if (typeof window.Echo !== 'undefined') {
        try {
            window.Echo.channel('autorizaciones-captura')
                .listen('.peticion.actualizada', function(e) {
                    console.log('⚡ Evento WebSocket de autorización recibido:', e);
                    cargarPeticiones();
                });
        } catch (err) {
            console.warn('Error al suscribir a autorizaciones-captura:', err);
        }
    }

    // Respaldo automático cada 5 segundos
    setInterval(cargarPeticiones, 5000);
    cargarPeticiones();
});
</script>
@endsection
