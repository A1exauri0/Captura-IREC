@extends('layouts.app')
@section('titulo', 'Trabajar Muestreo — Validación')

@section('contenido')
<style>
    .validador-wrap {
        display: flex;
        flex-direction: column;
        gap: 12px;
        height: calc(100vh - 96px);
        min-height: 540px;
    }
    .validador-header {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .validador-nombre {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 1.08rem;
        font-weight: 800;
        color: #0f172a;
        word-break: break-all;
        margin-top: 2px;
    }
    .validador-visor-box {
        position: relative;
        flex: 1 1 auto;
        background: #0f172a;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: inset 0 2px 6px rgba(0, 0, 0, 0.25);
    }
    .validador-visor-box iframe {
        width: 100%;
        height: 100%;
        border: 0;
        background: #ffffff;
    }
    .validador-overlay {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 12px;
        z-index: 15;
        padding: 24px;
        text-align: center;
    }
    .validador-overlay.oscuro {
        background: rgba(15, 23, 42, 0.78);
        color: #ffffff;
    }
    .validador-overlay.claro {
        background: #ffffff;
        color: #475569;
    }
    .validador-acciones {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 24px;
    }
    .btn-val-decision {
        min-width: 210px;
        padding: 12px 28px;
        border-radius: 12px;
        border: none;
        font-size: 1.05rem;
        font-weight: 800;
        color: #ffffff !important;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        cursor: pointer;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.14);
        transition: transform 0.12s ease, filter 0.15s ease, opacity 0.15s ease;
    }
    .btn-val-decision:hover:not(:disabled) {
        transform: translateY(-1px);
        filter: brightness(1.05);
    }
    .btn-val-decision:disabled {
        opacity: 0.45;
        cursor: not-allowed;
        box-shadow: none;
    }
    .btn-val-ok {
        background: linear-gradient(135deg, #059669, #10b981);
    }
    .btn-val-bad {
        background: linear-gradient(135deg, #dc2626, #ef4444);
    }
    .val-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 10px;
        border-radius: 8px;
        font-size: 0.78rem;
        font-weight: 700;
        border: 1px solid transparent;
    }
</style>

<div class="validador-wrap">
    <!-- Barra superior de información -->
    <div class="validador-header">
        <div style="min-width: 0; flex: 1 1 320px;">
            <div class="d-flex align-items-center flex-wrap" style="gap: 8px; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">
                <span><i class="fa-solid fa-file-pdf text-danger mr-1"></i>Nombre Capturado</span>
                <span id="lblDelegacionVal" class="badge badge-light border text-dark">—</span>
                <span id="lblOrigenPdfVal" class="badge badge-secondary">Origen: —</span>
            </div>
            <div id="lblNombreCapturadoVal" class="validador-nombre">Cargando archivo...</div>
        </div>

        <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
            <span id="badgeMuestreoInfo" class="val-badge" style="background:#f0f9ff;color:#0369a1;border-color:#bae6fd;">
                Muestreo: —
            </span>
            <span id="badgeProgresoVal" class="val-badge" style="background:#ecfdf5;color:#047857;border-color:#a7f3d0;">
                Revisados: 0 / 0
            </span>
            <span id="badgeErroresVal" class="val-badge" style="background:#fef3c7;color:#b45309;border-color:#fde68a;">
                Errores: 0 / 0
            </span>
            <span id="badgeActivosVal" class="val-badge" style="background:#eef2ff;color:#4338ca;border-color:#c7d2fe;" title="Validadores trabajando simultáneamente">
                <i class="fa-solid fa-users"></i> En sesión: 1
            </span>
        </div>
    </div>

    <!-- Visor PDF -->
    <div class="validador-visor-box">
        <iframe id="visorPdfValidador" src="about:blank"></iframe>

        <div id="overlayCargaValidador" class="validador-overlay oscuro">
            <i class="fa-solid fa-spinner fa-spin fa-2x text-info"></i>
            <span id="lblTextoOverlayVal" class="font-weight-bold">Buscando siguiente PDF del muestreo...</span>
        </div>

        <div id="overlayErrorPdfValidador" class="validador-overlay claro d-none">
            <i class="fa-solid fa-file-circle-exclamation fa-3x text-warning"></i>
            <h5 class="font-weight-bold text-dark mb-1">No se pudo visualizar el PDF</h5>
            <p id="lblMensajeErrorPdfVal" class="text-muted mb-2" style="max-width: 480px; font-size: 0.9rem;">
                Conecta tu carpeta compartida con el botón <strong>VPN Directo</strong> de la barra superior para leer el archivo por ruta directa.
            </p>
            <div class="d-flex flex-wrap justify-content-center" style="gap: 10px;">
                <button type="button" id="btnConectarVpnDesdeVisor" class="btn btn-primary font-weight-bold">
                    <i class="fa-solid fa-network-wired mr-1"></i> Conectar VPN Directo
                </button>
                <button type="button" id="btnReintentarPdfVal" class="btn btn-outline-secondary font-weight-bold">
                    <i class="fa-solid fa-rotate mr-1"></i> Reintentar
                </button>
            </div>
        </div>

        <div id="overlayVacioValidador" class="validador-overlay claro d-none">
            <i class="fa-solid fa-circle-check fa-3x text-success"></i>
            <h5 class="font-weight-bold text-dark mb-1">Sin archivos pendientes de muestreo</h5>
            <p id="lblMensajeVacioVal" class="text-muted mb-2" style="max-width: 420px; font-size: 0.9rem;">
                No hay archivos pendientes por validar en este momento.
            </p>
            <button type="button" id="btnReintentarValidador" class="btn btn-primary font-weight-bold">
                <i class="fa-solid fa-rotate mr-1"></i> Buscar nuevamente
            </button>
        </div>
    </div>

    <!-- Dos botones centrales ✅ / ❌ -->
    <div class="validador-acciones">
        <button type="button" id="btnValCorrecto" class="btn-val-decision btn-val-ok" disabled>
            <span style="font-size: 1.25rem; line-height: 1;">✅</span>
            <span>Correcto</span>
        </button>

        <button type="button" id="btnValIncorrecto" class="btn-val-decision btn-val-bad" disabled>
            <span style="font-size: 1.25rem; line-height: 1;">❌</span>
            <span>Incorrecto</span>
        </button>
    </div>
</div>

<!-- Modal Catálogo de Motivos al pulsar ❌ -->
<div class="modal fade" id="modalMotivoValidador" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title font-weight-bold mb-0">
                    <span class="mr-1">❌</span> Indicar motivo del error
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-4">
                <div class="form-group mb-2">
                    <label for="selectMotivoValidador" class="font-weight-bold text-uppercase small text-muted">
                        ¿Por qué el archivo no está bien?
                    </label>
                    <select id="selectMotivoValidador" class="form-control">
                        @foreach(($catalogoMotivos ?? []) as $mot)
                            <option value="{{ $mot->codigo }}">{{ $mot->codigo }} — {{ $mot->motivo_rechazo }}</option>
                        @endforeach
                    </select>
                </div>
                <p id="lblAccionMotivoVal" class="small font-weight-bold text-warning mb-0"></p>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary font-weight-bold" data-dismiss="modal">Cancelar</button>
                <button type="button" id="btnConfirmarMotivoVal" class="btn btn-danger font-weight-bold">
                    <i class="fa-solid fa-paper-plane mr-1"></i> Confirmar Error
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const CATALOGO_MOTIVOS = @json($catalogoMotivos ?? []);
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const visor = document.getElementById('visorPdfValidador');
    const overlayCarga = document.getElementById('overlayCargaValidador');
    const lblOverlay = document.getElementById('lblTextoOverlayVal');
    const overlayError = document.getElementById('overlayErrorPdfValidador');
    const lblErrorPdf = document.getElementById('lblMensajeErrorPdfVal');
    const overlayVacio = document.getElementById('overlayVacioValidador');
    const lblVacio = document.getElementById('lblMensajeVacioVal');
    const lblNombre = document.getElementById('lblNombreCapturadoVal');
    const lblDel = document.getElementById('lblDelegacionVal');
    const lblOrigen = document.getElementById('lblOrigenPdfVal');
    const badgeMuestreo = document.getElementById('badgeMuestreoInfo');
    const badgeProgreso = document.getElementById('badgeProgresoVal');
    const badgeErrores = document.getElementById('badgeErroresVal');
    const badgeActivos = document.getElementById('badgeActivosVal');

    const btnOk = document.getElementById('btnValCorrecto');
    const btnBad = document.getElementById('btnValIncorrecto');
    const btnReintentar = document.getElementById('btnReintentarValidador');
    const btnConectarVpnVisor = document.getElementById('btnConectarVpnDesdeVisor');
    const btnReintentarPdf = document.getElementById('btnReintentarPdfVal');

    const selMotivo = document.getElementById('selectMotivoValidador');
    const lblAccionMot = document.getElementById('lblAccionMotivoVal');
    const btnConfirmarMot = document.getElementById('btnConfirmarMotivoVal');

    let archivoActual = null;
    let blobUrlActual = null;
    let procesando = false;

    const actualizarAccionMotivo = () => {
        if (!selMotivo || !lblAccionMot) return;
        const found = CATALOGO_MOTIVOS.find(m => m.codigo === selMotivo.value);
        lblAccionMot.textContent = found ? `Acción sugerida: ${found.accion_correctiva}` : '';
    };
    selMotivo?.addEventListener('change', actualizarAccionMotivo);
    actualizarAccionMotivo();

    const setBotonesHabilitados = (hab) => {
        btnOk.disabled = !hab;
        btnBad.disabled = !hab;
    };

    const mostrarCarga = (msg) => {
        lblOverlay.textContent = msg || 'Cargando...';
        overlayCarga.classList.remove('d-none');
        overlayError.classList.add('d-none');
        overlayVacio.classList.add('d-none');
        setBotonesHabilitados(false);
    };

    const ocultarOverlays = () => {
        overlayCarga.classList.add('d-none');
        overlayError.classList.add('d-none');
        overlayVacio.classList.add('d-none');
    };

    const liberarBlobAnterior = () => {
        if (blobUrlActual) {
            try { URL.revokeObjectURL(blobUrlActual); } catch (_) {}
            blobUrlActual = null;
        }
    };

    const actualizarBadges = (m) => {
        if (!m) return;
        badgeMuestreo.textContent = `Muestreo #${m.id} · ${m.fecha_laboral} (${m.turno})`;
        badgeProgreso.textContent = `Revisados: ${m.revisados} / ${m.muestra}`;
        badgeErrores.textContent = `Errores: ${m.errores_detectados} / ${m.errores_permitidos}`;
        if (m.validadores_activos !== undefined) {
            badgeActivos.innerHTML = `<i class="fa-solid fa-users"></i> En sesión: ${m.validadores_activos}`;
        }
    };

    async function cargarPdfEnVisor() {
        if (!archivoActual) return;
        mostrarCarga('Cargando PDF...');
        liberarBlobAnterior();

        try {
            // 1. Intentar leer por ruta directa desde VPN Directo conectado en el navegador (navbar)
            if (window.VpnDirectoGlobal && window.VpnDirectoGlobal.estaConectado() && archivoActual.ruta_origen) {
                const blobVpn = await window.VpnDirectoGlobal.leerPdf(archivoActual.ruta_origen);
                if (blobVpn && blobVpn.size > 100) {
                    blobUrlActual = URL.createObjectURL(blobVpn);
                    visor.src = blobUrlActual;
                    lblOrigen.textContent = 'Origen: VPN Directo ✓';
                    lblOrigen.className = 'badge badge-success';
                    ocultarOverlays();
                    setBotonesHabilitados(true);
                    return;
                }
            }

            // 2. Respaldo: pedir al servidor (VPN servidor -> caché SSD -> Stellum)
            const resp = await fetch(archivoActual.url_pdf + '?t=' + Date.now(), { credentials: 'same-origin' });
            if (!resp.ok) {
                throw new Error(`HTTP ${resp.status}`);
            }
            const blob = await resp.blob();
            if (!blob || blob.size <= 100) {
                throw new Error('Archivo vacío');
            }
            const origenSrv = resp.headers.get('X-Pdf-Origen') || 'servidor';
            blobUrlActual = URL.createObjectURL(blob);
            visor.src = blobUrlActual;
            lblOrigen.textContent = origenSrv === 'vpn-directo-servidor' ? 'Origen: VPN Servidor ✓' : 'Origen: Stellum / Caché';
            lblOrigen.className = origenSrv === 'vpn-directo-servidor' ? 'badge badge-success' : 'badge badge-info';
            ocultarOverlays();
            setBotonesHabilitados(true);
        } catch (err) {
            visor.src = 'about:blank';
            overlayCarga.classList.add('d-none');
            overlayError.classList.remove('d-none');
            lblOrigen.textContent = 'Origen: No encontrado';
            lblOrigen.className = 'badge badge-danger';
            lblErrorPdf.innerHTML = `No se pudo abrir el PDF desde el servidor (${err.message || '404'}). Conecta tu carpeta compartida con <strong>VPN Directo</strong> para abrirlo por ruta directa:<br><code class="small">${archivoActual.ruta_origen || archivoActual.archivo_original || ''}</code>`;
            setBotonesHabilitados(true);
        }
    }

    async function cargarSiguiente() {
        procesando = true;
        archivoActual = null;
        mostrarCarga('Buscando siguiente PDF del muestreo...');
        try {
            if (window.VpnDirectoGlobal) {
                await window.VpnDirectoGlobal.restaurar();
            }
            const resp = await fetch("{{ route('validador.muestreo.siguiente') }}", {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const data = await resp.json();
            if (!data.ok || !data.archivo) {
                ocultarOverlays();
                lblNombre.textContent = '—';
                lblDel.textContent = '—';
                lblOrigen.textContent = 'Origen: —';
                visor.src = 'about:blank';
                lblVacio.textContent = data.mensaje || 'No hay archivos pendientes de muestreo.';
                overlayVacio.classList.remove('d-none');
                setBotonesHabilitados(false);
                return;
            }

            archivoActual = data.archivo;
            lblNombre.textContent = archivoActual.archivo_capturado || archivoActual.archivo_original || 'Sin nombre';
            lblDel.textContent = archivoActual.delegacion || '—';
            actualizarBadges(data.muestreo);
            await cargarPdfEnVisor();
        } catch (err) {
            ocultarOverlays();
            lblVacio.textContent = 'Error de conexión al obtener siguiente PDF: ' + (err.message || err);
            overlayVacio.classList.remove('d-none');
        } finally {
            procesando = false;
        }
    }

    async function enviarDictamen(resultado, motivoCodigo = null) {
        if (!archivoActual || procesando) return;
        procesando = true;
        mostrarCarga(resultado === 'correcto' ? 'Guardando ✅ Correcto...' : 'Guardando ❌ Error...');
        try {
            const url = "{{ url('/validador-muestreo') }}/" + archivoActual.id + "/dictaminar";
            const resp = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    resultado,
                    motivo_codigo: motivoCodigo
                })
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                throw new Error(data.mensaje || data.message || 'No se pudo guardar la validación.');
            }
            if (typeof $ !== 'undefined' && $('#modalMotivoValidador').modal) {
                $('#modalMotivoValidador').modal('hide');
            }
            await cargarSiguiente();
        } catch (err) {
            ocultarOverlays();
            setBotonesHabilitados(true);
            alert('Error: ' + (err.message || err));
        } finally {
            procesando = false;
        }
    }

    btnOk.addEventListener('click', () => enviarDictamen('correcto'));
    btnBad.addEventListener('click', () => {
        if (!archivoActual || procesando) return;
        actualizarAccionMotivo();
        if (typeof $ !== 'undefined' && $('#modalMotivoValidador').modal) {
            $('#modalMotivoValidador').modal('show');
        }
    });

    btnConfirmarMot?.addEventListener('click', () => {
        const codigo = selMotivo?.value || '';
        if (!codigo) return;
        enviarDictamen('incorrecto', codigo);
    });
    btnReintentar?.addEventListener('click', cargarSiguiente);
    btnReintentarPdf?.addEventListener('click', cargarPdfEnVisor);
    btnConectarVpnVisor?.addEventListener('click', async () => {
        if (window.VpnDirectoGlobal) {
            await window.VpnDirectoGlobal.conectarODesconectar(true);
        }
    });

    // Al conectar o reconectar VPN Directo desde la navbar, recargar automáticamente el PDF actual
    window.addEventListener('vpn-directo-cambiado', (ev) => {
        if (ev.detail && ev.detail.conectado && archivoActual) {
            cargarPdfEnVisor();
        }
    });

    cargarSiguiente();
});
</script>
@endsection
