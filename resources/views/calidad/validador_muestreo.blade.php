@extends('layouts.app')
@section('titulo', 'Trabajar Muestreo — Validación')

@section('contenido')
<style>
    .validador-wrap {
        display: flex;
        flex-direction: column;
        gap: 10px;
        height: calc(100vh - 96px);
        min-height: 540px;
    }
    .validador-header {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 10px 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .validador-bloques-wrap {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        gap: 6px;
    }
    .btn-bloque-sello {
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 4px 10px;
        border-radius: 8px;
        border: 1.5px solid #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
        cursor: pointer;
        transition: all 0.14s ease;
        min-width: 58px;
    }
    .btn-bloque-sello:hover {
        border-color: #0284c7;
        background: #f0f9ff;
    }
    .btn-bloque-sello .blk-lbl {
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
        line-height: 1.1;
    }
    .btn-bloque-sello .blk-val {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.92rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.25;
    }
    .btn-bloque-sello.bloque-mal {
        background: #fee2e2;
        border-color: #dc2626;
        box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.18);
    }
    .btn-bloque-sello.bloque-mal .blk-lbl {
        color: #991b1b;
    }
    .btn-bloque-sello.bloque-mal .blk-val {
        color: #b91c1c;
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
        padding: 10px 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        gap: 16px;
    }
    .val-grupo {
        display: flex;
        align-items: center;
        gap: 8px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 6px 12px;
    }
    .val-grupo-titulo {
        font-size: 0.75rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #334155;
        margin-right: 4px;
    }
    .btn-val-opt {
        padding: 8px 15px;
        border-radius: 9px;
        border: 2px solid transparent;
        font-size: 0.88rem;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        cursor: pointer;
        transition: all 0.14s ease;
    }
    .btn-val-opt:disabled {
        opacity: 0.4;
        cursor: not-allowed;
    }
    .btn-val-ok {
        background: #ecfdf5;
        color: #047857;
        border-color: #a7f3d0;
    }
    .btn-val-ok:hover:not(:disabled),
    .btn-val-ok.activo {
        background: #059669;
        color: #ffffff;
        border-color: #047857;
        box-shadow: 0 3px 8px rgba(5, 150, 105, 0.35);
    }
    .btn-val-bad {
        background: #fef2f2;
        color: #b91c1c;
        border-color: #fecaca;
    }
    .btn-val-bad:hover:not(:disabled),
    .btn-val-bad.activo {
        background: #dc2626;
        color: #ffffff;
        border-color: #b91c1c;
        box-shadow: 0 3px 8px rgba(220, 38, 38, 0.35);
    }
    .btn-val-guardar {
        padding: 10px 24px;
        border-radius: 10px;
        border: none;
        background: linear-gradient(135deg, #0369a1, #0284c7);
        color: #ffffff;
        font-size: 0.95rem;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        box-shadow: 0 4px 10px rgba(2, 132, 199, 0.3);
        transition: all 0.14s ease;
    }
    .btn-val-guardar:hover:not(:disabled) {
        filter: brightness(1.07);
        transform: translateY(-1px);
    }
    .btn-val-guardar:disabled {
        opacity: 0.4;
        cursor: not-allowed;
        box-shadow: none;
    }
    .btn-val-omitir {
        padding: 10px 16px;
        border-radius: 10px;
        border: 2px solid #cbd5e1;
        background: #f8fafc;
        color: #475569;
        font-size: 0.88rem;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        transition: all 0.14s ease;
    }
    .btn-val-omitir:hover:not(:disabled) {
        background: #fef3c7;
        border-color: #f59e0b;
        color: #92400e;
    }
    .btn-val-omitir:disabled {
        opacity: 0.4;
        cursor: not-allowed;
    }
    .val-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 8px;
        font-size: 0.76rem;
        font-weight: 700;
        border: 1px solid transparent;
    }
</style>

<div class="validador-wrap">
    <!-- Barra superior compacta: solo estado del muestreo y metadatos -->
    <div class="validador-header">
        <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap: 8px;">
            <div class="d-flex align-items-center flex-wrap" style="gap: 8px; font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">
                <span><i class="fa-solid fa-file-pdf text-danger mr-1"></i>Validación de Muestreo</span>
                <span id="lblDelegacionVal" class="badge badge-light border text-dark">—</span>
                <span id="lblPaginasVal" class="badge badge-light border text-dark">Págs: —</span>
                <span id="lblOrigenPdfVal" class="badge badge-secondary">Origen: —</span>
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
                <button type="button" id="btnOmitirDesdeErrorVal" class="btn btn-outline-warning font-weight-bold text-dark">
                    <i class="fa-solid fa-forward-step mr-1"></i> Omitir y traer otro PDF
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

    <!-- Pie del visor: Nombre capturado en bloques clicables (centrado) -->
    <div class="validador-header text-center" style="padding: 8px 14px;">
        <div class="d-flex align-items-center justify-content-center flex-wrap" style="gap: 6px;">
            <span class="small font-weight-bold text-uppercase text-muted">
                Nombre capturado <small class="text-lowercase font-weight-normal">(clic en un bloque si está mal)</small>:
            </span>
        </div>
        <div id="contenedorBloquesNombreVal" class="validador-bloques-wrap">
            <span class="text-muted small">Cargando archivo...</span>
        </div>
    </div>

    <!-- Barra central: 2 checks + 2 errores (Indexación e Imágenes) + Guardar -->
    <div class="validador-acciones">
        <!-- Grupo 1: Indexación -->
        <div class="val-grupo">
            <span class="val-grupo-titulo"><i class="fa-solid fa-font text-primary mr-1"></i>Indexación:</span>
            <button type="button" id="btnIdxOk" class="btn-val-opt btn-val-ok" disabled>
                <span>✅</span> <span>Correcto</span>
            </button>
            <button type="button" id="btnIdxBad" class="btn-val-opt btn-val-bad" disabled>
                <span>❌</span> <span id="lblBtnIdxBad">Error</span>
            </button>
        </div>

        <!-- Grupo 2: Imágenes -->
        <div class="val-grupo">
            <span class="val-grupo-titulo"><i class="fa-solid fa-images text-info mr-1"></i>Imágenes:</span>
            <button type="button" id="btnImgOk" class="btn-val-opt btn-val-ok" disabled>
                <span>✅</span> <span>Correcto</span>
            </button>
            <button type="button" id="btnImgBad" class="btn-val-opt btn-val-bad" disabled>
                <span>❌</span> <span id="lblBtnImgBad">Error</span>
            </button>
        </div>

        <!-- Omitir (descarta este PDF del muestreo y trae otro nuevo) -->
        <button type="button" id="btnOmitirArchivoVal" class="btn-val-omitir" disabled title="Descartar este PDF del muestreo y obtener otro que no haya estado en el muestreo">
            <i class="fa-solid fa-forward-step"></i>
            <span>Omitir</span>
        </button>

        <!-- Guardar y Siguiente -->
        <button type="button" id="btnGuardarDictamenVal" class="btn-val-guardar" disabled>
            <i class="fa-solid fa-floppy-disk"></i>
            <span>Guardar y Siguiente</span>
        </button>
    </div>
</div>

<!-- Modal 1: Error de Indexación -->
<div class="modal fade" id="modalErrorIndexacion" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title font-weight-bold mb-0">
                    <span class="mr-1">❌</span> Error de Indexación
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-4">
                <div class="form-group mb-3">
                    <label for="selectMotivoIdxVal" class="font-weight-bold text-uppercase small text-muted">
                        Motivo de inconsistencia (Indexación)
                    </label>
                    <select id="selectMotivoIdxVal" class="form-control">
                        @foreach(($motivosIndexacion ?? []) as $mot)
                            <option value="{{ $mot->codigo }}" {{ $mot->codigo === 'EI' ? 'selected' : '' }}>{{ $mot->codigo }} — {{ $mot->motivo_rechazo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label class="font-weight-bold text-uppercase small text-muted d-block mb-1">
                        ¿Qué campo(s) están mal? (opcional)
                    </label>
                    <div id="contenedorCamposMalModal" class="d-flex flex-wrap" style="gap: 6px;"></div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary font-weight-bold" data-dismiss="modal">Cancelar</button>
                <button type="button" id="btnConfirmarErrorIdx" class="btn btn-danger font-weight-bold">
                    <i class="fa-solid fa-check mr-1"></i> Confirmar Error Indexación
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal 2: Errores de Imágenes (con vista previa de la página + lista de imágenes a agregar) -->
<div class="modal fade" id="modalErrorImagenes" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl" role="document">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title font-weight-bold mb-0">
                    <span class="mr-1">❌</span> Errores de Imágenes (por página)
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-3">
                <div class="row">
                    <!-- Vista previa de la página del PDF + botones rápidos de selección de hoja -->
                    <div class="col-12 col-lg-7 mb-3 mb-lg-0">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="small font-weight-bold text-uppercase text-muted">
                                <i class="fa-solid fa-eye text-primary mr-1"></i>Vista previa — <span id="lblPaginaPreviewImg" class="text-dark">Página 1</span>
                            </span>
                            <div class="btn-group btn-group-sm">
                                <button type="button" id="btnPrevPagImgModal" class="btn btn-outline-secondary" title="Página anterior">
                                    <i class="fa-solid fa-chevron-left"></i>
                                </button>
                                <button type="button" id="btnNextPagImgModal" class="btn btn-outline-secondary" title="Página siguiente">
                                    <i class="fa-solid fa-chevron-right"></i>
                                </button>
                            </div>
                        </div>
                        <div class="mb-2">
                            <div class="text-muted" style="font-size: 0.72rem;">Haz clic en una hoja para verla y agregarla automáticamente a la lista con el error seleccionado:</div>
                            <div id="selectorHojasModalImg" class="d-flex flex-wrap mt-1" style="gap: 4px; max-height: 68px; overflow-y: auto;"></div>
                        </div>
                        <div class="border rounded bg-dark overflow-hidden" style="height: 390px;">
                            <iframe id="iframePreviewImgModal" src="about:blank" style="width: 100%; height: 100%; border: 0; background: #ffffff;"></iframe>
                        </div>
                    </div>

                    <!-- Controles y lista de imágenes que se agregarán -->
                    <div class="col-12 col-lg-5 d-flex flex-column">
                        <p class="small text-muted mb-2">
                            Selecciona la página/imagen que tiene error y agrégala a la lista.
                            <strong id="lblTotalPagsModalImg" class="text-dark"></strong>
                        </p>

                        <div class="form-row align-items-end mb-3">
                            <div class="col-4">
                                <label for="inputNumPaginaErr" class="small font-weight-bold text-uppercase text-muted mb-1">Página</label>
                                <input type="number" id="inputNumPaginaErr" class="form-control form-control-sm font-weight-bold text-center" min="1" value="1">
                            </div>
                            <div class="col-8">
                                <label for="selectMotivoImgVal" class="small font-weight-bold text-uppercase text-muted mb-1">Error de Imagen</label>
                                <select id="selectMotivoImgVal" class="form-control form-control-sm">
                                    @foreach(($motivosImagenes ?? []) as $mot)
                                        <option value="{{ $mot->codigo }}">{{ $mot->codigo }} — {{ $mot->motivo_rechazo }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 mt-2">
                                <button type="button" id="btnAgregarErrorImg" class="btn btn-sm btn-outline-danger btn-block font-weight-bold">
                                    <i class="fa-solid fa-plus mr-1"></i> Agregar página a la lista de errores
                                </button>
                            </div>
                        </div>

                        <div class="small font-weight-bold text-uppercase text-muted mb-1">
                            Imágenes con error que se agregarán (<span id="lblConteoErroresImgModal">0</span>):
                        </div>
                        <div class="border rounded p-2 bg-light flex-grow-1" style="min-height: 180px; max-height: 260px; overflow-y: auto;">
                            <div id="listaErroresImgModal" class="d-flex flex-column" style="gap: 6px;">
                                <span class="text-muted small text-center py-4">Aún no has agregado errores de imagen.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary font-weight-bold" data-dismiss="modal">Cancelar</button>
                <button type="button" id="btnConfirmarErrorImg" class="btn btn-danger font-weight-bold">
                    <i class="fa-solid fa-check mr-1"></i> Confirmar Errores de Imágenes
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const MOTIVOS_IDX = @json($motivosIndexacion ?? []);
    const MOTIVOS_IMG = @json($motivosImagenes ?? []);
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const NOMBRES_CAMPOS = [
        'Delegación',
        'Sección',
        'Libro',
        'Tomo',
        'Volumen',
        'Fraccionamiento',
        'Año',
        'Inscripción',
        'Bis'
    ];
    const ETIQUETAS_CORTAS = ['1. Del.', '2. Secc.', '3. Libro', '4. Tomo', '5. Vol.', '6. Fracc.', '7. Año', '8. Inscr.', '9. Bis'];

    const visor = document.getElementById('visorPdfValidador');
    const overlayCarga = document.getElementById('overlayCargaValidador');
    const lblOverlay = document.getElementById('lblTextoOverlayVal');
    const overlayError = document.getElementById('overlayErrorPdfValidador');
    const lblErrorPdf = document.getElementById('lblMensajeErrorPdfVal');
    const overlayVacio = document.getElementById('overlayVacioValidador');
    const lblVacio = document.getElementById('lblMensajeVacioVal');
    const contBloques = document.getElementById('contenedorBloquesNombreVal');
    const lblDel = document.getElementById('lblDelegacionVal');
    const lblPags = document.getElementById('lblPaginasVal');
    const lblOrigen = document.getElementById('lblOrigenPdfVal');
    const badgeMuestreo = document.getElementById('badgeMuestreoInfo');
    const badgeProgreso = document.getElementById('badgeProgresoVal');
    const badgeErrores = document.getElementById('badgeErroresVal');
    const badgeActivos = document.getElementById('badgeActivosVal');

    const btnIdxOk = document.getElementById('btnIdxOk');
    const btnIdxBad = document.getElementById('btnIdxBad');
    const lblBtnIdxBad = document.getElementById('lblBtnIdxBad');
    const btnImgOk = document.getElementById('btnImgOk');
    const btnImgBad = document.getElementById('btnImgBad');
    const lblBtnImgBad = document.getElementById('lblBtnImgBad');
    const btnGuardar = document.getElementById('btnGuardarDictamenVal');
    const btnOmitir = document.getElementById('btnOmitirArchivoVal');
    const btnOmitirDesdeError = document.getElementById('btnOmitirDesdeErrorVal');

    const btnReintentar = document.getElementById('btnReintentarValidador');
    const btnConectarVpnVisor = document.getElementById('btnConectarVpnDesdeVisor');
    const btnReintentarPdf = document.getElementById('btnReintentarPdfVal');

    // Modal Indexación
    const selMotivoIdx = document.getElementById('selectMotivoIdxVal');
    const contCamposModal = document.getElementById('contenedorCamposMalModal');
    const btnConfirmarIdx = document.getElementById('btnConfirmarErrorIdx');

    // Modal Imágenes
    const inputNumPagErr = document.getElementById('inputNumPaginaErr');
    const selMotivoImg = document.getElementById('selectMotivoImgVal');
    const btnAgregarErrImg = document.getElementById('btnAgregarErrorImg');
    const listaErrImgModal = document.getElementById('listaErroresImgModal');
    const lblTotalPagsModal = document.getElementById('lblTotalPagsModalImg');
    const lblConteoErrImgModal = document.getElementById('lblConteoErroresImgModal');
    const lblPagPreviewImg = document.getElementById('lblPaginaPreviewImg');
    const selectorHojasModal = document.getElementById('selectorHojasModalImg');
    const iframePreviewImg = document.getElementById('iframePreviewImgModal');
    const btnPrevPagImg = document.getElementById('btnPrevPagImgModal');
    const btnNextPagImg = document.getElementById('btnNextPagImgModal');
    const btnConfirmarImg = document.getElementById('btnConfirmarErrorImg');

    let archivoActual = null;
    let muestreoActualId = null;
    let blobUrlActual = null;
    let procesando = false;
    let segmentosActuales = [];
    let erroresImgBorrador = [];

    let estadoValidacion = {
        indexacion: null,       // 'correcto' | 'incorrecto'
        indexacionMotivo: null, // 'EI', 'SS', ...
        camposMal: [],          // ['Año', 'Libro', ...]
        imagenes: null,         // 'correcto' | 'incorrecto'
        imagenesErrores: [],    // [{ pagina: 2, codigo: 'HD' }, ...]
    };

    function extraerSegmentosSellos(nombre) {
        const limpio = String(nombre || '').replace(/\.pdf$/i, '').trim().replace(/-/g, '_');
        if (!limpio) return [];
        const partes = limpio.split('_');
        if (partes.length === 9) return partes;
        if (partes.length > 9) {
            const del = partes[0];
            const secc = partes[1];
            const libro = partes[2];
            const bis = partes[partes.length - 1];
            const inscr = partes[partes.length - 2];
            const anio = partes[partes.length - 3];
            let idxVol = 4;
            for (let i = 4; i <= partes.length - 5; i++) {
                if (/^\d{2,3}$/.test(partes[i])) {
                    idxVol = i;
                    break;
                }
            }
            const tomo = partes.slice(3, idxVol).join('_');
            const vol = partes[idxVol] || '00';
            const fracc = partes.slice(idxVol + 1, partes.length - 3).join('_');
            return [del, secc, libro, tomo, vol, fracc, anio, inscr, bis];
        }
        return partes;
    }

    function renderizarBloquesNombre() {
        if (!contBloques) return;
        if (!segmentosActuales.length) {
            contBloques.innerHTML = '<span class="text-muted small">—</span>';
            return;
        }
        contBloques.innerHTML = '';
        segmentosActuales.forEach((valor, idx) => {
            const nombreCampo = NOMBRES_CAMPOS[idx] || `Campo ${idx + 1}`;
            const etiquetaCorta = ETIQUETAS_CORTAS[idx] || `${idx + 1}.`;
            const estaMal = estadoValidacion.camposMal.includes(nombreCampo);

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn-bloque-sello' + (estaMal ? ' bloque-mal' : '');
            btn.title = estaMal
                ? `${nombreCampo} marcado como incorrecto (clic para desmarcar)`
                : `Clic para marcar ${nombreCampo} como error de indexación`;
            btn.innerHTML = `
                <span class="blk-lbl">${estaMal ? '❌ ' : ''}${etiquetaCorta}</span>
                <span class="blk-val">${valor || '—'}</span>
            `;
            btn.addEventListener('click', () => {
                if (!archivoActual || procesando) return;
                const pos = estadoValidacion.camposMal.indexOf(nombreCampo);
                if (pos === -1) {
                    estadoValidacion.camposMal.push(nombreCampo);
                    estadoValidacion.indexacion = 'incorrecto';
                    if (!estadoValidacion.indexacionMotivo) {
                        estadoValidacion.indexacionMotivo = 'EI';
                    }
                } else {
                    estadoValidacion.camposMal.splice(pos, 1);
                    if (estadoValidacion.camposMal.length === 0 && estadoValidacion.indexacionMotivo === 'EI') {
                        estadoValidacion.indexacion = null;
                        estadoValidacion.indexacionMotivo = null;
                    }
                }
                renderizarBloquesNombre();
                actualizarUiSeleccion();
            });
            contBloques.appendChild(btn);
        });
    }

    const actualizarUiSeleccion = () => {
        btnIdxOk.classList.toggle('activo', estadoValidacion.indexacion === 'correcto');
        btnIdxBad.classList.toggle('activo', estadoValidacion.indexacion === 'incorrecto');

        if (estadoValidacion.indexacion === 'incorrecto') {
            const mot = estadoValidacion.indexacionMotivo || 'EI';
            const camposStr = estadoValidacion.camposMal.length > 0 ? `: ${estadoValidacion.camposMal.join(', ')}` : '';
            lblBtnIdxBad.textContent = `Error (${mot}${camposStr})`;
        } else {
            lblBtnIdxBad.textContent = 'Error';
        }

        btnImgOk.classList.toggle('activo', estadoValidacion.imagenes === 'correcto');
        btnImgBad.classList.toggle('activo', estadoValidacion.imagenes === 'incorrecto');

        if (estadoValidacion.imagenes === 'incorrecto' && estadoValidacion.imagenesErrores.length > 0) {
            if (estadoValidacion.imagenesErrores.length === 1) {
                const e0 = estadoValidacion.imagenesErrores[0];
                lblBtnImgBad.textContent = `Error (Pág.${e0.pagina}: ${e0.codigo})`;
            } else {
                lblBtnImgBad.textContent = `Error (${estadoValidacion.imagenesErrores.length} imágenes)`;
            }
        } else {
            lblBtnImgBad.textContent = 'Error';
        }

        const listoGuardar = !!(archivoActual && !procesando && estadoValidacion.indexacion && estadoValidacion.imagenes);
        btnGuardar.disabled = !listoGuardar;
    };

    const reiniciarEstadoValidacion = () => {
        estadoValidacion = {
            indexacion: null,
            indexacionMotivo: null,
            camposMal: [],
            imagenes: null,
            imagenesErrores: [],
        };
        erroresImgBorrador = [];
        renderizarBloquesNombre();
        actualizarUiSeleccion();
    };

    const setControlesHabilitados = (hab) => {
        btnIdxOk.disabled = !hab;
        btnIdxBad.disabled = !hab;
        btnImgOk.disabled = !hab;
        btnImgBad.disabled = !hab;
        if (btnOmitir) btnOmitir.disabled = !hab;
        if (!hab) {
            btnGuardar.disabled = true;
        } else {
            actualizarUiSeleccion();
        }
    };

    function renderizarCamposEnModalIdx() {
        if (!contCamposModal) return;
        contCamposModal.innerHTML = '';
        NOMBRES_CAMPOS.forEach((nom, i) => {
            const checked = estadoValidacion.camposMal.includes(nom);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm ' + (checked ? 'btn-danger font-weight-bold' : 'btn-outline-secondary');
            btn.textContent = `${checked ? '❌ ' : ''}${i + 1}. ${nom}`;
            btn.addEventListener('click', () => {
                const pos = estadoValidacion.camposMal.indexOf(nom);
                if (pos === -1) estadoValidacion.camposMal.push(nom);
                else estadoValidacion.camposMal.splice(pos, 1);
                renderizarCamposEnModalIdx();
                renderizarBloquesNombre();
            });
            contCamposModal.appendChild(btn);
        });
    }

    function agregarErrorImagenPorPagina(pag, cod) {
        const p = Math.max(1, parseInt(pag || '1', 10));
        const c = String(cod || '').trim();
        if (!c) return;
        const yaExiste = erroresImgBorrador.some(x => x.pagina === p && x.codigo === c);
        if (!yaExiste) {
            erroresImgBorrador.push({ pagina: p, codigo: c });
            erroresImgBorrador.sort((a, b) => a.pagina - b.pagina);
        }
        renderizarListaErroresImgModal();
        renderizarSelectorHojasModal(p);
    }

    function renderizarSelectorHojasModal(pagActiva = 1) {
        if (!selectorHojasModal) return;
        const maxPags = Math.max(1, parseInt(archivoActual?.paginas || 1, 10));
        selectorHojasModal.innerHTML = '';
        for (let p = 1; p <= maxPags; p++) {
            const tieneErr = erroresImgBorrador.some(x => x.pagina === p);
            const esActiva = (p === pagActiva);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-xs font-weight-bold ' + (
                tieneErr
                    ? 'btn-danger'
                    : (esActiva ? 'btn-primary' : 'btn-outline-secondary')
            );
            btn.style.minWidth = '42px';
            btn.textContent = tieneErr ? `❌ ${p}` : `Pág ${p}`;
            btn.title = `Ver hoja ${p} y agregarla a la lista de errores`;
            btn.addEventListener('click', () => {
                actualizarPreviewPaginaModalImg(p);
                agregarErrorImagenPorPagina(p, selMotivoImg?.value || '');
            });
            selectorHojasModal.appendChild(btn);
        }
    }

    function actualizarPreviewPaginaModalImg(pag) {
        const maxPags = Math.max(1, parseInt(archivoActual?.paginas || 1, 10));
        const p = Math.min(maxPags, Math.max(1, parseInt(pag || 1, 10)));
        if (inputNumPagErr) inputNumPagErr.value = String(p);
        if (lblPagPreviewImg) lblPagPreviewImg.textContent = `Página ${p} de ${maxPags}`;
        if (iframePreviewImg) {
            const baseUrl = blobUrlActual || (archivoActual ? archivoActual.url_pdf : '');
            if (baseUrl) {
                iframePreviewImg.src = `${baseUrl}#page=${p}`;
            } else {
                iframePreviewImg.src = 'about:blank';
            }
        }
        renderizarSelectorHojasModal(p);
    }

    function renderizarListaErroresImgModal() {
        if (lblConteoErrImgModal) {
            lblConteoErrImgModal.textContent = String(erroresImgBorrador.length);
        }
        if (!listaErrImgModal) return;
        if (!erroresImgBorrador.length) {
            listaErrImgModal.innerHTML = '<span class="text-muted small text-center py-4">Aún no has agregado errores de imagen.</span>';
            return;
        }
        listaErrImgModal.innerHTML = '';
        erroresImgBorrador.forEach((item, idx) => {
            const mot = MOTIVOS_IMG.find(m => m.codigo === item.codigo);
            const desc = mot ? `${mot.codigo} — ${mot.motivo_rechazo}` : item.codigo;
            const row = document.createElement('div');
            row.className = 'd-flex align-items-center justify-content-between bg-white border rounded px-2.5 py-1.5';
            row.innerHTML = `
                <button type="button" class="btn btn-link p-0 text-left small text-decoration-none btn-ver-pag-lista" title="Ver página ${item.pagina}">
                    <span class="badge badge-danger mr-1">Pág. ${item.pagina}</span>
                    <strong class="text-dark">${desc}</strong>
                </button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5 btn-quitar-pag-lista" title="Quitar">&times;</button>
            `;
            row.querySelector('.btn-ver-pag-lista').addEventListener('click', () => {
                actualizarPreviewPaginaModalImg(item.pagina);
            });
            row.querySelector('.btn-quitar-pag-lista').addEventListener('click', () => {
                erroresImgBorrador.splice(idx, 1);
                renderizarListaErroresImgModal();
                renderizarSelectorHojasModal(parseInt(inputNumPagErr?.value || '1', 10));
            });
            listaErrImgModal.appendChild(row);
        });
    }

    const mostrarCarga = (msg) => {
        lblOverlay.textContent = msg || 'Cargando...';
        overlayCarga.classList.remove('d-none');
        overlayError.classList.add('d-none');
        overlayVacio.classList.add('d-none');
        setControlesHabilitados(false);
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
        muestreoActualId = m.id || muestreoActualId;
        badgeMuestreo.textContent = `${m.folio || ('Muestreo #' + m.id)} · ${m.fecha_laboral} (${m.turno})`;
        badgeProgreso.textContent = `Revisados: ${m.revisados} / ${m.muestra}`;
        badgeErrores.textContent = `Errores: ${m.errores_detectados} / ${m.errores_permitidos}`;
        if (m.validadores_activos !== undefined) {
            badgeActivos.innerHTML = `<i class="fa-solid fa-users"></i> En sesión: ${m.validadores_activos}`;
        }
    };

    // Sincronización en vivo cada 5 segundos cuando varios validadores trabajan a la vez
    async function actualizarProgresoVivo() {
        if (!muestreoActualId || !archivoActual || procesando) return;
        try {
            const url = "{{ url('/validador-muestreo/progreso') }}/" + muestreoActualId;
            const resp = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!resp.ok) return;
            const data = await resp.json();
            if (!data.ok || !data.muestreo) return;
            actualizarBadges(data.muestreo);
            // Si otro validador finalizó este muestreo (aprobado o alcanzó el máximo de errores), pasar al siguiente muestreo
            if (data.muestreo.finalizado) {
                mostrarCarga(`Muestreo ${data.muestreo.folio} finalizado (${data.muestreo.estado.toUpperCase()}). Pasando al siguiente muestreo...`);
                setTimeout(() => cargarSiguiente(), 1200);
            }
        } catch (_) {}
    }
    setInterval(actualizarProgresoVivo, 5000);

    async function cargarPdfEnVisor() {
        if (!archivoActual) return;
        mostrarCarga('Cargando PDF...');
        liberarBlobAnterior();

        try {
            if (window.VpnDirectoGlobal && window.VpnDirectoGlobal.estaConectado() && archivoActual.ruta_origen) {
                const blobVpn = await window.VpnDirectoGlobal.leerPdf(archivoActual.ruta_origen);
                if (blobVpn && blobVpn.size > 100) {
                    blobUrlActual = URL.createObjectURL(blobVpn);
                    visor.src = blobUrlActual;
                    lblOrigen.textContent = 'Origen: VPN Directo ✓';
                    lblOrigen.className = 'badge badge-success';
                    ocultarOverlays();
                    setControlesHabilitados(true);
                    return;
                }
            }

            const resp = await fetch(archivoActual.url_pdf + '?t=' + Date.now(), { credentials: 'same-origin' });
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            const blob = await resp.blob();
            if (!blob || blob.size <= 100) throw new Error('Archivo vacío');

            const origenSrv = resp.headers.get('X-Pdf-Origen') || 'servidor';
            blobUrlActual = URL.createObjectURL(blob);
            visor.src = blobUrlActual;
            lblOrigen.textContent = origenSrv === 'vpn-directo-servidor' ? 'Origen: VPN Servidor ✓' : 'Origen: Stellum / Caché';
            lblOrigen.className = origenSrv === 'vpn-directo-servidor' ? 'badge badge-success' : 'badge badge-info';
            ocultarOverlays();
            setControlesHabilitados(true);
        } catch (err) {
            visor.src = 'about:blank';
            overlayCarga.classList.add('d-none');
            overlayError.classList.remove('d-none');
            lblOrigen.textContent = 'Origen: No encontrado';
            lblOrigen.className = 'badge badge-danger';
            lblErrorPdf.innerHTML = `No se pudo abrir el PDF desde el servidor (${err.message || '404'}). Conecta tu carpeta compartida con <strong>VPN Directo</strong> para abrirlo por ruta directa:<br><code class="small">${archivoActual.ruta_origen || archivoActual.archivo_original || ''}</code>`;
            setControlesHabilitados(true);
        }
    }

    async function cargarSiguiente() {
        procesando = true;
        archivoActual = null;
        segmentosActuales = [];
        reiniciarEstadoValidacion();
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
                contBloques.innerHTML = '<span class="text-muted small">—</span>';
                lblDel.textContent = '—';
                lblPags.textContent = 'Págs: —';
                lblOrigen.textContent = 'Origen: —';
                visor.src = 'about:blank';
                lblVacio.textContent = data.mensaje || 'No hay archivos pendientes de muestreo.';
                overlayVacio.classList.remove('d-none');
                setControlesHabilitados(false);
                return;
            }

            archivoActual = data.archivo;
            const nombreMostrar = archivoActual.archivo_capturado || archivoActual.archivo_original || '';
            segmentosActuales = extraerSegmentosSellos(nombreMostrar);
            renderizarBloquesNombre();
            lblDel.textContent = archivoActual.delegacion || '—';
            lblPags.textContent = `Págs: ${archivoActual.paginas || 1}`;
            actualizarBadges(data.muestreo);
            await cargarPdfEnVisor();
        } catch (err) {
            ocultarOverlays();
            lblVacio.textContent = 'Error de conexión al obtener siguiente PDF: ' + (err.message || err);
            overlayVacio.classList.remove('d-none');
        } finally {
            procesando = false;
            actualizarUiSeleccion();
        }
    }

    async function guardarDictamen() {
        if (!archivoActual || procesando || !estadoValidacion.indexacion || !estadoValidacion.imagenes) return;
        procesando = true;
        mostrarCarga('Guardando validación...');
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
                    indexacion_estado: estadoValidacion.indexacion,
                    indexacion_motivo: estadoValidacion.indexacion === 'incorrecto' ? (estadoValidacion.indexacionMotivo || 'EI') : null,
                    indexacion_campos_mal: estadoValidacion.indexacion === 'incorrecto' ? estadoValidacion.camposMal : [],
                    imagenes_estado: estadoValidacion.imagenes,
                    imagenes_errores: estadoValidacion.imagenes === 'incorrecto' ? estadoValidacion.imagenesErrores : [],
                })
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                throw new Error(data.mensaje || data.message || 'No se pudo guardar la validación.');
            }
            await cargarSiguiente();
        } catch (err) {
            ocultarOverlays();
            setControlesHabilitados(true);
            alert('Error: ' + (err.message || err));
        } finally {
            procesando = false;
            actualizarUiSeleccion();
        }
    }

    // Eventos Indexación
    btnIdxOk.addEventListener('click', () => {
        estadoValidacion.indexacion = 'correcto';
        estadoValidacion.indexacionMotivo = null;
        estadoValidacion.camposMal = [];
        renderizarBloquesNombre();
        actualizarUiSeleccion();
    });
    btnIdxBad.addEventListener('click', () => {
        if (!archivoActual || procesando) return;
        if (estadoValidacion.indexacionMotivo && selMotivoIdx) {
            selMotivoIdx.value = estadoValidacion.indexacionMotivo;
        }
        renderizarCamposEnModalIdx();
        if (typeof $ !== 'undefined' && $('#modalErrorIndexacion').modal) {
            $('#modalErrorIndexacion').modal('show');
        }
    });
    btnConfirmarIdx?.addEventListener('click', () => {
        estadoValidacion.indexacion = 'incorrecto';
        estadoValidacion.indexacionMotivo = selMotivoIdx?.value || 'EI';
        if (typeof $ !== 'undefined' && $('#modalErrorIndexacion').modal) {
            $('#modalErrorIndexacion').modal('hide');
        }
        renderizarBloquesNombre();
        actualizarUiSeleccion();
    });

    // Eventos Imágenes
    btnImgOk.addEventListener('click', () => {
        estadoValidacion.imagenes = 'correcto';
        estadoValidacion.imagenesErrores = [];
        actualizarUiSeleccion();
    });
    btnImgBad.addEventListener('click', () => {
        if (!archivoActual || procesando) return;
        const maxPags = Math.max(1, parseInt(archivoActual.paginas || 1, 10));
        if (inputNumPagErr) {
            inputNumPagErr.max = String(maxPags);
            inputNumPagErr.value = '1';
        }
        if (lblTotalPagsModal) {
            lblTotalPagsModal.textContent = `(Total de páginas: ${maxPags})`;
        }
        erroresImgBorrador = estadoValidacion.imagenesErrores.map(x => ({ ...x }));
        renderizarListaErroresImgModal();
        actualizarPreviewPaginaModalImg(1);
        if (typeof $ !== 'undefined' && $('#modalErrorImagenes').modal) {
            $('#modalErrorImagenes').modal('show');
        }
    });
    inputNumPagErr?.addEventListener('change', () => actualizarPreviewPaginaModalImg(inputNumPagErr.value));
    btnPrevPagImg?.addEventListener('click', () => actualizarPreviewPaginaModalImg((parseInt(inputNumPagErr?.value || '1', 10) || 1) - 1));
    btnNextPagImg?.addEventListener('click', () => actualizarPreviewPaginaModalImg((parseInt(inputNumPagErr?.value || '1', 10) || 1) + 1));
    btnAgregarErrImg?.addEventListener('click', () => {
        agregarErrorImagenPorPagina(inputNumPagErr?.value || '1', selMotivoImg?.value || '');
    });
    btnConfirmarImg?.addEventListener('click', () => {
        // Si no pulsó "+ Agregar" pero seleccionó una página y motivo, incluirlo automáticamente
        if (erroresImgBorrador.length === 0) {
            const pag = Math.max(1, parseInt(inputNumPagErr?.value || '1', 10));
            const cod = selMotivoImg?.value || '';
            if (cod) {
                erroresImgBorrador.push({ pagina: pag, codigo: cod });
            }
        }
        if (erroresImgBorrador.length === 0) return;
        estadoValidacion.imagenes = 'incorrecto';
        estadoValidacion.imagenesErrores = erroresImgBorrador.map(x => ({ ...x }));
        if (typeof $ !== 'undefined' && $('#modalErrorImagenes').modal) {
            $('#modalErrorImagenes').modal('hide');
        }
        actualizarUiSeleccion();
    });

    async function omitirArchivoActual() {
        if (!archivoActual || procesando) return;
        let confirmado = false;
        if (typeof Swal !== 'undefined') {
            const resConf = await Swal.fire({
                icon: 'question',
                title: '¿Omitir este PDF del muestreo?',
                text: 'Se descartará este archivo del muestreo y se reemplazará automáticamente por otro PDF que no haya estado en el muestreo.',
                showCancelButton: true,
                confirmButtonColor: '#f59e0b',
                confirmButtonText: 'Sí, omitir y traer otro',
                cancelButtonText: 'Cancelar',
            });
            confirmado = resConf.isConfirmed;
        } else {
            confirmado = confirm('¿Omitir este PDF del muestreo y reemplazarlo por otro que no haya estado en el muestreo?');
        }
        if (!confirmado) return;

        procesando = true;
        setControlesHabilitados(false);
        mostrarCarga('Omitiendo PDF y buscando reemplazo...');

        try {
            const url = `{{ url('/validador-muestreo') }}/${archivoActual.id}/omitir`;
            const resp = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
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
                    icon: 'info',
                    title: data.mensaje || 'PDF omitido y reemplazado.',
                    showConfirmButton: false,
                    timer: 2600,
                });
            }
            await cargarSiguiente();
        } catch (err) {
            ocultarOverlays();
            setControlesHabilitados(true);
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'error', title: 'Error', text: err.message || 'No se pudo omitir el archivo.' });
            } else {
                alert('Error: ' + (err.message || err));
            }
        } finally {
            procesando = false;
            actualizarUiSeleccion();
        }
    }

    btnGuardar.addEventListener('click', guardarDictamen);
    btnOmitir?.addEventListener('click', omitirArchivoActual);
    btnOmitirDesdeError?.addEventListener('click', omitirArchivoActual);
    btnReintentar?.addEventListener('click', cargarSiguiente);
    btnReintentarPdf?.addEventListener('click', cargarPdfEnVisor);
    btnConectarVpnVisor?.addEventListener('click', async () => {
        if (window.VpnDirectoGlobal) {
            await window.VpnDirectoGlobal.conectarODesconectar(true);
        }
    });

    window.addEventListener('vpn-directo-cambiado', (ev) => {
        if (ev.detail && ev.detail.conectado && archivoActual) {
            cargarPdfEnVisor();
        }
    });

    cargarSiguiente();
});
</script>
@endsection
