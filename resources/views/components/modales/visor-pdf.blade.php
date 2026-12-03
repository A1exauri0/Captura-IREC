<!-- Componente reutilizable: Modal Visor de PDF (VPN Directo del Navbar o Caché SSD / Servidor) -->
<div class="modal fade" id="modalVisorPdfGlobal" tabindex="-1" role="dialog" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document" style="max-width: 96%;">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header py-2 px-3 bg-dark text-white align-items-center">
                <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                    <i class="fa-solid fa-file-pdf text-danger"></i>
                    <h6 class="modal-title font-weight-bold mb-0" id="lblVisorPdfTitulo" style="font-size: 0.9rem;">
                        Visor de PDF
                    </h6>
                    <span id="badgeVisorPdfEstado" class="badge badge-secondary" style="display: none;"></span>
                    <span id="badgeVisorPdfOrigen" class="badge badge-secondary">Cargando...</span>
                </div>
                <button type="button" class="close text-white ml-2" data-dismiss="modal" aria-label="Cerrar" style="opacity: 0.9;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0 bg-secondary position-relative" style="height: 74vh;">
                <div id="spinnerVisorPdfGlobal"
                     class="position-absolute w-100 h-100 d-flex flex-column align-items-center justify-content-center text-white"
                     style="inset: 0; background: rgba(15, 23, 42, 0.72); z-index: 5; display: none !important;">
                    <i class="fa-solid fa-spinner fa-spin fa-2x mb-2"></i>
                    <span class="text-sm font-weight-bold" id="lblVisorPdfCargando">Cargando PDF...</span>
                </div>
                <iframe id="iframeVisorPdfGlobal" src="" style="width: 100%; height: 100%; border: 0; background: #525659;"></iframe>
            </div>
            <div class="px-3 py-2 border-top" id="boxVisorPdfFooter" style="background: #f8fafc;">
                <div class="text-center pb-2 mb-2 border-bottom">
                    <div class="text-xs text-uppercase text-muted font-weight-bold">Nombre del PDF</div>
                    <div id="lblVisorPdfNombre" class="font-mono font-weight-bold text-slate-900 text-break" style="font-size: 1rem;">-</div>
                    <div id="rowVisorPdfOriginal" class="text-xs text-muted mt-1" style="display: none;">
                        Original: <span class="font-mono" id="lblVisorPdfOriginal">-</span>
                    </div>
                </div>
                <div class="row align-items-center text-xs">
                    <div class="col-md-5 mb-2 mb-md-0">
                        <div class="font-weight-bold text-uppercase text-muted mb-1" id="lblVisorPdfCol1Titulo">Detalle</div>
                        <div id="lblVisorPdfCol1Texto" class="font-weight-bold text-slate-800" style="white-space: pre-wrap;">-</div>
                        <div id="lblVisorPdfCol1Subtexto" class="text-muted mt-0.5"></div>
                    </div>
                    <div class="col-md-4 mb-2 mb-md-0 text-md-center">
                        <div class="font-weight-bold text-uppercase text-muted" id="lblVisorPdfCol2Titulo">Información</div>
                        <div id="lblVisorPdfCol2Texto" class="font-weight-bold text-slate-800">-</div>
                        <div id="lblVisorPdfCol2Subtexto" class="text-muted mt-0.5"></div>
                    </div>
                    <div class="col-md-3 text-md-right">
                        <div class="font-weight-bold text-uppercase text-muted" id="lblVisorPdfCol3Titulo">Responsable</div>
                        <div id="lblVisorPdfCol3Texto" class="font-weight-bold text-slate-800">-</div>
                        <div id="lblVisorPdfCol3Subtexto" class="text-muted mt-0.5"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@once
<script>
    (function () {
        if (window.abrirModalVisorPdf) return;

        let blobUrlActual = null;
        let modalPadreActual = null;

        function obtenerEls() {
            return {
                modal: document.getElementById('modalVisorPdfGlobal'),
                iframe: document.getElementById('iframeVisorPdfGlobal'),
                spinner: document.getElementById('spinnerVisorPdfGlobal'),
                lblCargando: document.getElementById('lblVisorPdfCargando'),
                lblTitulo: document.getElementById('lblVisorPdfTitulo'),
                badgeEstado: document.getElementById('badgeVisorPdfEstado'),
                badgeOrigen: document.getElementById('badgeVisorPdfOrigen'),
                footer: document.getElementById('boxVisorPdfFooter'),
                lblNombre: document.getElementById('lblVisorPdfNombre'),
                rowOrig: document.getElementById('rowVisorPdfOriginal'),
                lblOrig: document.getElementById('lblVisorPdfOriginal'),
                col1Tit: document.getElementById('lblVisorPdfCol1Titulo'),
                col1Txt: document.getElementById('lblVisorPdfCol1Texto'),
                col1Sub: document.getElementById('lblVisorPdfCol1Subtexto'),
                col2Tit: document.getElementById('lblVisorPdfCol2Titulo'),
                col2Txt: document.getElementById('lblVisorPdfCol2Texto'),
                col2Sub: document.getElementById('lblVisorPdfCol2Subtexto'),
                col3Tit: document.getElementById('lblVisorPdfCol3Titulo'),
                col3Txt: document.getElementById('lblVisorPdfCol3Texto'),
                col3Sub: document.getElementById('lblVisorPdfCol3Subtexto'),
            };
        }

        function mostrarSpinner(visible, texto = 'Cargando PDF...') {
            const { spinner, lblCargando } = obtenerEls();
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

        document.addEventListener('DOMContentLoaded', function () {
            const { iframe } = obtenerEls();
            iframe?.addEventListener('load', () => {
                if (iframe.getAttribute('src')) {
                    mostrarSpinner(false);
                }
            });

            if (window.jQuery) {
                window.jQuery('#modalVisorPdfGlobal').on('hidden.bs.modal', function () {
                    liberarBlob();
                    const els = obtenerEls();
                    if (els.iframe) els.iframe.src = '';
                    mostrarSpinner(false);
                    if (modalPadreActual && window.jQuery('#' + modalPadreActual).hasClass('show')) {
                        window.jQuery('body').addClass('modal-open');
                    }
                    modalPadreActual = null;
                });
            }
        });

        window.abrirModalVisorPdf = async function (opts = {}) {
            const els = obtenerEls();
            if (!els.modal || !els.iframe) return;

            liberarBlob();
            els.iframe.src = '';
            modalPadreActual = opts.modalPadreId || null;

            if (els.lblTitulo) els.lblTitulo.textContent = opts.titulo || 'Visor de PDF';
            if (els.badgeEstado) {
                if (opts.badgeTexto) {
                    els.badgeEstado.textContent = opts.badgeTexto;
                    els.badgeEstado.className = opts.badgeClase || 'badge badge-secondary';
                    els.badgeEstado.style.display = 'inline-block';
                } else {
                    els.badgeEstado.style.display = 'none';
                }
            }

            if (els.footer) els.footer.style.background = opts.footerBg || '#f8fafc';
            if (els.lblNombre) els.lblNombre.textContent = opts.nombre || '-';

            if (els.rowOrig && els.lblOrig) {
                if (opts.nombreOriginal && opts.nombreOriginal !== opts.nombre) {
                    els.lblOrig.textContent = opts.nombreOriginal;
                    els.rowOrig.style.display = 'block';
                } else {
                    els.rowOrig.style.display = 'none';
                }
            }

            if (els.col1Tit) els.col1Tit.textContent = opts.col1Titulo || 'Motivo / Detalle';
            if (els.col1Txt) {
                els.col1Txt.textContent = opts.col1Texto || '—';
                els.col1Txt.className = opts.col1Clase || 'font-weight-bold text-slate-800';
            }
            if (els.col1Sub) els.col1Sub.textContent = opts.col1Subtexto || '';

            if (els.col2Tit) els.col2Tit.textContent = opts.col2Titulo || 'Capturista';
            if (els.col2Txt) {
                els.col2Txt.textContent = opts.col2Texto || '-';
                els.col2Txt.className = opts.col2Clase || 'font-weight-bold text-slate-800';
            }
            if (els.col2Sub) els.col2Sub.textContent = opts.col2Subtexto || '';

            if (els.col3Tit) els.col3Tit.textContent = opts.col3Titulo || 'Validador / Fecha';
            if (els.col3Txt) {
                els.col3Txt.textContent = opts.col3Texto || '-';
                els.col3Txt.className = opts.col3Clase || 'font-weight-bold text-slate-800';
            }
            if (els.col3Sub) els.col3Sub.textContent = opts.col3Subtexto || '';

            if (els.badgeOrigen) {
                els.badgeOrigen.className = 'badge badge-secondary';
                els.badgeOrigen.textContent = 'Cargando...';
            }

            mostrarSpinner(true, 'Buscando PDF...');
            if (window.jQuery) {
                window.jQuery('#modalVisorPdfGlobal').modal('show');
            }

            // 1. Si el usuario tiene VPN Directo conectado en el Navbar, leer directo desde la VPN
            if (
                window.VpnDirectoGlobal &&
                typeof window.VpnDirectoGlobal.estaConectado === 'function' &&
                window.VpnDirectoGlobal.estaConectado() &&
                opts.rutaOrigen
            ) {
                try {
                    mostrarSpinner(true, 'Leyendo PDF desde VPN Directo...');
                    const blob = await window.VpnDirectoGlobal.leerPdf(opts.rutaOrigen);
                    if (blob && blob.size > 100) {
                        blobUrlActual = URL.createObjectURL(blob);
                        if (els.badgeOrigen) {
                            els.badgeOrigen.className = 'badge badge-success';
                            els.badgeOrigen.textContent = 'VPN Directo ✓';
                        }
                        els.iframe.src = blobUrlActual;
                        return;
                    }
                } catch (_) {}
            }

            // 2. Fallback automático: servir desde Caché SSD / Servidor
            if (!opts.urlPdf) {
                mostrarSpinner(false);
                if (els.badgeOrigen) {
                    els.badgeOrigen.className = 'badge badge-danger';
                    els.badgeOrigen.textContent = 'Sin origen PDF';
                }
                return;
            }

            if (els.badgeOrigen) {
                els.badgeOrigen.className = 'badge badge-info';
                els.badgeOrigen.textContent = 'Caché SSD / Servidor';
            }
            mostrarSpinner(true, 'Cargando desde Caché SSD / Servidor...');
            els.iframe.src = opts.urlPdf;
        };
    })();
</script>
@endonce
