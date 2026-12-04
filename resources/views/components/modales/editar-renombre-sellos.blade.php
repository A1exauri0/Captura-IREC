@php
    $catalogoFraccModal = [];
    try {
        $catalogoFraccModal = \App\Models\FraccionamientoColonia::orderBy('id')->pluck('nombre', 'id')->toArray();
    } catch (\Throwable $e) {
        $catalogoFraccModal = [];
    }
    $reglasJsVer = @filemtime(public_path('js/captura/capturaReglas.js')) ?: time();
@endphp

@once
    <style>
        #modalEditarRenombreSellos .modal-dialog {
            max-width: 92vw;
            width: 92vw;
            height: 88vh;
            margin: 5vh auto;
        }
        #modalEditarRenombreSellos .modal-content {
            height: 100%;
            border-radius: 12px;
            overflow: hidden;
            border: 0;
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.35);
        }
        #modalEditarRenombreSellos .er-sello-input {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 700;
            text-align: center;
            text-transform: uppercase;
            font-size: 0.92rem;
            height: 38px;
            border: 2px solid #cbd5e1;
            border-radius: 8px;
            background: #f8fafc;
            color: #0f172a;
            padding: 4px 6px;
        }
        #modalEditarRenombreSellos .er-sello-input:focus {
            border-color: #0284c7;
            background: #ffffff;
            box-shadow: 0 0 0 2px rgba(2, 132, 199, 0.18);
            outline: none;
        }
        #modalEditarRenombreSellos .er-sello-input[readonly] {
            background: #e0f2fe;
            border-color: #7dd3fc;
            cursor: not-allowed;
        }
        #modalEditarRenombreSellos .er-menu-catalogo {
            position: absolute;
            left: 0;
            top: 100%;
            margin-top: 3px;
            width: 280px;
            max-height: 210px;
            overflow-y: auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.18);
            z-index: 1065;
        }
        #modalEditarRenombreSellos .er-menu-catalogo button {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            text-align: left;
            padding: 6px 10px;
            border: 0;
            background: transparent;
            font-size: 0.78rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 700;
            color: #1e293b;
            cursor: pointer;
        }
        #modalEditarRenombreSellos .er-menu-catalogo button.activo,
        #modalEditarRenombreSellos .er-menu-catalogo button:hover {
            background: #0284c7;
            color: #ffffff;
        }
    </style>

    <div class="modal fade" id="modalEditarRenombreSellos" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content d-flex flex-column">
                <div class="modal-header py-2 px-4 d-flex align-items-center justify-content-between"
                    style="background: linear-gradient(135deg, #034d6d, #0284c7); color: #ffffff; min-height: 54px;">
                    <div class="d-flex align-items-center" style="gap: 10px;">
                        <h5 class="modal-title font-weight-bold m-0 text-white" style="font-size: 1.05rem;">
                            <i class="fa-solid fa-pen-to-square mr-2"></i>Editar Renombre de Sello
                        </h5>
                        <span id="erBadgeAccion" class="badge badge-light px-2 py-1" style="font-size: 0.75rem;">—</span>
                    </div>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar" style="opacity: 0.9;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="modal-body p-0 d-flex" style="flex: 1; min-height: 0;">
                    <!-- Columna Izquierda: Visor PDF -->
                    <div style="flex: 0 0 56%; max-width: 56%; height: 100%; background: #0f172a; border-right: 1px solid #cbd5e1;" class="d-flex flex-column">
                        <div class="px-3 py-2 text-xs text-white d-flex align-items-center justify-content-between" style="background: #1e293b;">
                            <span class="text-truncate">
                                <i class="fa-solid fa-file-pdf text-danger mr-1"></i>
                                Original: <strong id="erLblOriginal" class="font-mono">—</strong>
                            </span>
                            <a id="erLinkNuevaPestana" href="#" target="_blank" class="text-info ml-2 text-nowrap" style="font-size: 0.75rem;">
                                <i class="fa-solid fa-up-right-from-square mr-1"></i>Abrir aparte
                            </a>
                        </div>
                        <iframe id="erIframePdf" src="" style="width: 100%; flex: 1; border: 0; background: #1e293b;"></iframe>
                    </div>

                    <!-- Columna Derecha: 9 Bloques con reglas de Estación de Captura -->
                    <div class="p-4 d-flex flex-column justify-content-between" style="flex: 0 0 44%; max-width: 44%; height: 100%; overflow-y: auto; background: #ffffff;">
                        <div>
                            <div class="alert alert-info py-2 px-3 mb-3" style="font-size: 0.8rem; border-left: 4px solid #0284c7;">
                                <i class="fa-solid fa-shield-halved mr-1"></i>
                                Aplica las mismas reglas de validación de la <strong>Estación de Captura</strong>. Si el nombre coincide con el original se guardará como <strong>Validado</strong>.
                            </div>

                            <input type="hidden" id="erRegistroId">

                            <div class="row no-gutters" style="margin: 0 -4px;">
                                <div class="col-4 px-1 mb-2">
                                    <label for="erSelloDel" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">1. Del.</label>
                                    <input type="text" id="erSelloDel" maxlength="2" autocomplete="off" class="form-control er-sello-input">
                                </div>
                                <div class="col-4 px-1 mb-2">
                                    <label for="erSelloSecc" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">2. Secc.</label>
                                    <input type="text" id="erSelloSecc" maxlength="3" autocomplete="off" class="form-control er-sello-input">
                                </div>
                                <div class="col-4 px-1 mb-2">
                                    <label for="erSelloLibro" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">3. Libro</label>
                                    <input type="text" id="erSelloLibro" maxlength="6" autocomplete="off" class="form-control er-sello-input" placeholder="Ej. 11B">
                                </div>

                                <div class="col-8 px-1 mb-2 position-relative">
                                    <label for="erSelloTomo" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">4. Tomo (F2/F4 catálogo)</label>
                                    <div class="input-group">
                                        <input type="text" id="erSelloTomo" maxlength="30" autocomplete="off" class="form-control er-sello-input">
                                        <div class="input-group-append">
                                            <button type="button" id="erBtnMenuTomo" class="btn btn-outline-secondary btn-sm" tabindex="-1" title="Ver catálogo de Tomos">
                                                <i class="fa-solid fa-caret-down"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div id="erMenuTomo" class="er-menu-catalogo d-none"></div>
                                </div>
                                <div class="col-4 px-1 mb-2">
                                    <label for="erSelloVol" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">5. Vol.</label>
                                    <input type="text" id="erSelloVol" maxlength="3" autocomplete="off" class="form-control er-sello-input">
                                </div>

                                <div class="col-12 px-1 mb-2 position-relative">
                                    <label for="erSelloFracc" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">
                                        6. Fracc. (F2/F4 catálogo) <span id="erBadgeNumFracc" class="badge badge-info d-none ml-1"></span>
                                    </label>
                                    <div class="input-group">
                                        <input type="text" id="erSelloFracc" maxlength="55" autocomplete="off" class="form-control er-sello-input">
                                        <div class="input-group-append">
                                            <button type="button" id="erBtnMenuFracc" class="btn btn-outline-secondary btn-sm" tabindex="-1" title="Ver catálogo de Fraccionamientos">
                                                <i class="fa-solid fa-caret-down"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div id="erMenuFracc" class="er-menu-catalogo d-none" style="width: 100%;"></div>
                                </div>

                                <div class="col-4 px-1 mb-2">
                                    <label for="erSelloAnio" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">7. Año</label>
                                    <input type="text" id="erSelloAnio" maxlength="4" autocomplete="off" class="form-control er-sello-input">
                                </div>
                                <div class="col-4 px-1 mb-2">
                                    <label for="erSelloInscr" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">8. Inscr.</label>
                                    <input type="text" id="erSelloInscr" maxlength="6" autocomplete="off" class="form-control er-sello-input">
                                </div>
                                <div class="col-4 px-1 mb-2">
                                    <label for="erSelloBis" class="d-block text-center font-weight-bold text-muted mb-1" style="font-size: 0.72rem;">9. BIS</label>
                                    <input type="text" id="erSelloBis" maxlength="3" autocomplete="off" class="form-control er-sello-input">
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="font-weight-bold text-muted mb-1" style="font-size: 0.78rem;">Vista previa del nombre:</label>
                                <div id="erPreviewNombre" class="p-2 border rounded text-center font-mono font-weight-bold"
                                    style="background: #f8fafc; color: #0f172a; font-size: 0.92rem; word-break: break-all;">—</div>
                            </div>

                            <div id="erAlertaValidacion" class="alert alert-danger py-2 px-3 mt-2 mb-0 d-none" style="font-size: 0.8rem;"></div>
                        </div>

                        <div class="border-top pt-3 mt-3 d-flex justify-content-between align-items-center" style="gap: 8px;">
                            <button type="button" id="erBtnUsarOriginal" class="btn btn-sm btn-outline-secondary font-weight-bold" title="Cargar el nombre original en los 9 bloques">
                                <i class="fa-solid fa-rotate-left mr-1"></i>Usar original
                            </button>
                            <div class="d-flex" style="gap: 8px;">
                                <button type="button" class="btn btn-sm btn-secondary px-3 font-weight-bold" data-dismiss="modal">Cancelar</button>
                                <button type="button" id="erBtnGuardar" class="btn btn-sm btn-primary px-4 font-weight-bold"
                                    style="background: linear-gradient(135deg, #034d6d, #0284c7); border: 0;">
                                    <i class="fa-solid fa-floppy-disk mr-1"></i>Guardar Cambios
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.CATALOGO_FRACCIONAMIENTOS_POR_ID = window.CATALOGO_FRACCIONAMIENTOS_POR_ID || @json($catalogoFraccModal);
    </script>
    <script src="{{ asset('js/captura/capturaReglas.js') }}?v={{ $reglasJsVer }}"></script>
    <script>
        (function () {
            if (window.__modalEditarRenombreSellosInit) return;
            window.__modalEditarRenombreSellosInit = true;

            const modalEl = document.getElementById('modalEditarRenombreSellos');
            if (!modalEl) return;

            const ids = ['erSelloDel', 'erSelloSecc', 'erSelloLibro', 'erSelloTomo', 'erSelloVol', 'erSelloFracc', 'erSelloAnio', 'erSelloInscr', 'erSelloBis'];
            const campos = ids.map(id => document.getElementById(id));
            const previewEl = document.getElementById('erPreviewNombre');
            const badgeAccionEl = document.getElementById('erBadgeAccion');
            const alertaValEl = document.getElementById('erAlertaValidacion');
            const lblOriginalEl = document.getElementById('erLblOriginal');
            const linkNuevaPestanaEl = document.getElementById('erLinkNuevaPestana');
            const iframeEl = document.getElementById('erIframePdf');
            const inputRegId = document.getElementById('erRegistroId');
            const badgeNumFracc = document.getElementById('erBadgeNumFracc');
            const btnGuardar = document.getElementById('erBtnGuardar');
            const btnUsarOriginal = document.getElementById('erBtnUsarOriginal');

            const menus = {
                3: document.getElementById('erMenuTomo'),
                5: document.getElementById('erMenuFracc'),
            };
            const estadoMenu = {
                3: { abierto: false, opciones: [], activo: 0 },
                5: { abierto: false, opciones: [], activo: 0 },
            };

            let archivoOriginalActual = '';
            let endpointActual = '{{ route("admin.analytics_sellos.reportes.editar_renombre") }}';
            let onSavedCallback = null;
            let isDeleting = false;

            const mapaFraccALibro = {};
            const listaFraccBd = [];
            Object.entries(window.CATALOGO_FRACCIONAMIENTOS_POR_ID || {})
                .map(([idLibro, nombre]) => {
                    const id = parseInt(idLibro, 10);
                    return { id, codigo: id > 0 ? String(id).padStart(2, '0') : '', valor: String(nombre || '').trim().toUpperCase() };
                })
                .filter(it => it.id > 0 && it.valor)
                .sort((a, b) => a.id - b.id)
                .forEach(it => {
                    if (!mapaFraccALibro[it.valor]) mapaFraccALibro[it.valor] = it.codigo;
                    listaFraccBd.push(it);
                });

            function quitarPdf(nombre) {
                return String(nombre || '').trim().replace(/\.pdf$/i, '');
            }

            function descomponerEn9Bloques(nombre) {
                const limpio = quitarPdf(nombre).toUpperCase();
                if (!limpio) return Array(9).fill('');
                const partes = limpio.split('_');
                if (partes.length === 9) return partes;
                if (partes.length < 9) {
                    return [...partes, ...Array(9 - partes.length).fill('')];
                }
                // Más de 9 partes por guiones bajos en Tomo o Fracc: ubicar Volumen (2-3 dígitos entre índice 4 y total-5)
                const total = partes.length;
                let idxVol = -1;
                for (let i = 4; i <= total - 5; i++) {
                    if (/^\d{2,3}$/.test(partes[i])) {
                        idxVol = i;
                        break;
                    }
                }
                if (idxVol === -1) idxVol = 4;
                return [
                    partes[0] || '',
                    partes[1] || '',
                    partes[2] || '',
                    partes.slice(3, idxVol).join('_'),
                    partes[idxVol] || '',
                    partes.slice(idxVol + 1, total - 3).join('_'),
                    partes[total - 3] || '',
                    partes[total - 2] || '',
                    partes[total - 1] || '',
                ];
            }

            function obtenerListaCatalogo(idx) {
                if (idx === 3) {
                    return (CapturaReglas.CATALOGO_TOMOS || []).map(valor => ({ valor, codigo: null }));
                }
                if (idx === 5) {
                    const base = (CapturaReglas.CATALOGO_FRACCIONAMIENTO || []).map(valor => ({ valor, codigo: null }));
                    return [...base, ...listaFraccBd];
                }
                return [];
            }

            function cerrarMenu(idx) {
                const m = menus[idx];
                if (m) m.classList.add('d-none');
                if (estadoMenu[idx]) {
                    estadoMenu[idx].abierto = false;
                    estadoMenu[idx].opciones = [];
                    estadoMenu[idx].activo = 0;
                }
            }

            function actualizarMenu(idx, valor, mostrarTodas = false) {
                if (idx !== 3 && idx !== 5) return;
                const lista = obtenerListaCatalogo(idx);
                const v = String(valor || '').trim().toUpperCase();
                let ops = [];
                if (!v) {
                    ops = mostrarTodas ? lista.slice() : [];
                } else if (/^\d+$/.test(v)) {
                    if (idx === 5 && !/^0{2,}$/.test(v)) {
                        const num = parseInt(v, 10);
                        ops = lista.filter(o => o.codigo && (o.codigo.startsWith(v) || parseInt(o.codigo, 10) === num));
                    } else if (mostrarTodas) {
                        ops = lista.slice();
                    }
                } else {
                    const sinPref = v.replace(/^\d+_/, '');
                    const pref = lista.filter(o => o.valor.startsWith(sinPref));
                    const cont = lista.filter(o => !o.valor.startsWith(sinPref) && o.valor.includes(sinPref));
                    ops = [...pref, ...cont];
                }

                const menu = menus[idx];
                const est = estadoMenu[idx];
                est.opciones = ops;
                est.activo = 0;
                if (!ops.length) {
                    cerrarMenu(idx);
                    return;
                }

                menu.innerHTML = '';
                ops.forEach((op, i) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = i === 0 ? 'activo' : '';
                    btn.innerHTML = `<span>${op.valor}</span>${op.codigo ? `<span class="badge badge-light ml-2">#${op.codigo}</span>` : ''}`;
                    btn.addEventListener('mousedown', (ev) => {
                        ev.preventDefault();
                        aplicarOpcionCatalogo(idx, op);
                    });
                    menu.appendChild(btn);
                });
                menu.classList.remove('d-none');
                est.abierto = true;
            }

            function aplicarOpcionCatalogo(idx, op) {
                if (!op || !campos[idx]) return;
                campos[idx].value = op.valor;
                cerrarMenu(idx);
                if (idx === 3 && (op.valor.includes('ACTOS_Y_CONTRATOS') || op.valor.includes('CREDITO_AGRICOLA')) && campos[1]) {
                    campos[1].value = '02';
                }
                if (idx === 5) {
                    const libroAuto = op.codigo || mapaFraccALibro[op.valor] || null;
                    if (libroAuto && campos[2]) {
                        campos[2].value = libroAuto;
                        badgeNumFracc.textContent = '#' + libroAuto;
                        badgeNumFracc.classList.remove('d-none');
                    } else {
                        badgeNumFracc.classList.add('d-none');
                    }
                }
                actualizarPreviewYEstado();
                if (campos[idx + 1]) {
                    campos[idx + 1].focus();
                    campos[idx + 1].select();
                }
            }

            function obtenerNombreArmado() {
                return campos.map(c => String(c?.value || '').trim().toUpperCase()).join('_');
            }

            function actualizarPreviewYEstado() {
                const valores = campos.map(c => String(c?.value || '').trim().toUpperCase());
                const hayAlguno = valores.some(v => v !== '');
                const armado = hayAlguno ? valores.join('_') : '';
                previewEl.textContent = armado ? (armado + '.pdf') : '—';

                const origLimpio = quitarPdf(archivoOriginalActual).toUpperCase();
                if (armado && origLimpio && armado === origLimpio) {
                    badgeAccionEl.className = 'badge badge-success px-2 py-1';
                    badgeAccionEl.textContent = 'VALIDADO (igual al original)';
                } else if (armado) {
                    badgeAccionEl.className = 'badge badge-warning px-2 py-1';
                    badgeAccionEl.textContent = 'RENOMBRADO';
                } else {
                    badgeAccionEl.className = 'badge badge-light px-2 py-1';
                    badgeAccionEl.textContent = '—';
                }

                // Validar en vivo con CapturaReglas (Regla 2 Sellos)
                if (armado && typeof CapturaReglas !== 'undefined' && typeof CapturaReglas.validarNombre === 'function') {
                    const res = CapturaReglas.validarNombre(armado, false, true);
                    if (!res.valido) {
                        alertaValEl.textContent = res.mensaje;
                        alertaValEl.classList.remove('d-none');
                    } else {
                        alertaValEl.classList.add('d-none');
                    }
                } else {
                    alertaValEl.classList.add('d-none');
                }
            }

            function cargarBloquesDesdeNombre(nombre) {
                const bloques = descomponerEn9Bloques(nombre);
                bloques.forEach((val, idx) => {
                    if (campos[idx]) campos[idx].value = val;
                });
                const fraccVal = (campos[5]?.value || '').trim().toUpperCase();
                const libAuto = mapaFraccALibro[fraccVal] || null;
                if (libAuto) {
                    badgeNumFracc.textContent = '#' + libAuto;
                    badgeNumFracc.classList.remove('d-none');
                } else {
                    badgeNumFracc.classList.add('d-none');
                }
                actualizarPreviewYEstado();
            }

            // Enlazar eventos con las MISMAS reglas que estacion_captura.blade.php
            campos.forEach((campo, idx) => {
                if (!campo) return;

                campo.addEventListener('focus', () => campo.select());
                campo.addEventListener('blur', () => {
                    if (idx === 3 || idx === 5) cerrarMenu(idx);
                });

                campo.addEventListener('beforeinput', (e) => {
                    if (campo.readOnly) { e.preventDefault(); return; }
                    if (!e.data || e.inputType.startsWith('delete')) return;
                    const ch = CapturaReglas.sanitizarTexto(e.data);
                    if (ch === '') { e.preventDefault(); return; }

                    const start = campo.selectionStart ?? campo.value.length;
                    const end = campo.selectionEnd ?? campo.value.length;

                    if (idx === 8) {
                        const proyectado = (campo.value.slice(0, start) + ch + campo.value.slice(end)).toUpperCase();
                        if (!'BIS'.startsWith(proyectado) && !/^\d{1,2}$/.test(proyectado)) {
                            e.preventDefault();
                        }
                    } else if (idx === 3 || idx === 5) {
                        const chNorm = ch.replace(/\s+/g, '_');
                        if (!/^[A-ZÑ0-9_]+$/.test(chNorm)) { e.preventDefault(); return; }
                        if (idx === 3) {
                            const proyectado = (campo.value.slice(0, start) + chNorm + campo.value.slice(end)).toUpperCase();
                            const base = CapturaReglas.extraerTextoBaseTomo(proyectado);
                            if (base.startsWith('F')) { e.preventDefault(); return; }
                        }
                    } else if (idx === 2) {
                        // Bloque 3 (Libro): dígitos con una letra B opcional al final (ej. 11B)
                        const proyectado = (campo.value.slice(0, start) + ch + campo.value.slice(end)).toUpperCase();
                        if (!/^\d+B?$/.test(proyectado) || /^0\d{2,}B?$/.test(proyectado)) {
                            e.preventDefault();
                            return;
                        }
                    } else {
                        if (!/^\d+$/.test(ch)) { e.preventDefault(); return; }
                        if (idx === 1) {
                            const proyectado = campo.value.slice(0, start) + ch + campo.value.slice(end);
                            if (/^0\d{2,}$/.test(proyectado)) { e.preventDefault(); return; }
                        }
                    }
                });

                campo.addEventListener('input', (e) => {
                    let limpio = CapturaReglas.sanitizarTexto(campo.value);
                    if (idx === 1 && /^0\d{2,}$/.test(limpio)) {
                        limpio = String(parseInt(limpio, 10)).padStart(2, '0');
                    }
                    if (idx === 2) {
                        limpio = limpio.replace(/[^0-9B]/g, '');
                        const mLibro = limpio.match(/^(\d+)(B)?/);
                        limpio = mLibro ? (mLibro[1] + (mLibro[2] || '')) : '';
                        if (/^0\d{2,}B?$/.test(limpio)) {
                            const sufB = limpio.endsWith('B') ? 'B' : '';
                            const numLib = limpio.replace(/B$/, '');
                            limpio = String(parseInt(numLib, 10)).padStart(2, '0') + sufB;
                        }
                    }
                    if (idx === 3 || idx === 5) {
                        limpio = limpio.replace(/\s+/g, '_');
                        if (e && e.isTrusted) {
                            actualizarMenu(idx, limpio, false);
                        } else {
                            cerrarMenu(idx);
                        }
                    }
                    if (campo.value !== limpio) campo.value = limpio;

                    if (idx === 3 && (limpio.includes('ACTOS_Y_CONTRATOS') || limpio.includes('CREDITO_AGRICOLA')) && campos[1]) {
                        campos[1].value = '02';
                    }
                    if (idx === 5) {
                        const libAuto = mapaFraccALibro[limpio.replace(/^\d+_/, '')] || null;
                        if (libAuto && campos[2]) {
                            campos[2].value = libAuto;
                            badgeNumFracc.textContent = '#' + libAuto;
                            badgeNumFracc.classList.remove('d-none');
                        } else {
                            badgeNumFracc.classList.add('d-none');
                        }
                    }

                    actualizarPreviewYEstado();

                    const val = campo.value;
                    const maxLen = parseInt(campo.getAttribute('maxlength') || '0', 10);
                    const esSaltoDosDigitos = !isDeleting && (
                        ((idx === 1 || idx === 3) && /^\d{2}$/.test(val)) ||
                        (idx === 5 && /^\d{2}$/.test(val) && (val === '00' || !estadoMenu[5]?.abierto)) ||
                        ((idx === 2 || idx === 4) && /^0\d$/.test(val))
                    );
                    if (((maxLen > 0 && val.length >= maxLen) || esSaltoDosDigitos) && idx < campos.length - 1) {
                        if (idx === 3 || idx === 5) cerrarMenu(idx);
                        campos[idx + 1].focus();
                        campos[idx + 1].select();
                    }
                });

                campo.addEventListener('keydown', (e) => {
                    isDeleting = (e.key === 'Backspace' || e.key === 'Delete');
                    if (idx === 3 || idx === 5) {
                        const est = estadoMenu[idx];
                        if (e.key === 'F2' || e.key === 'F4') {
                            e.preventDefault();
                            actualizarMenu(idx, campo.value, true);
                            return;
                        }
                        if (est.abierto) {
                            if (e.key === 'ArrowDown') {
                                e.preventDefault();
                                est.activo = (est.activo + 1) % est.opciones.length;
                                menus[idx].querySelectorAll('button').forEach((b, bi) => b.classList.toggle('activo', bi === est.activo));
                                return;
                            }
                            if (e.key === 'ArrowUp') {
                                e.preventDefault();
                                est.activo = (est.activo - 1 + est.opciones.length) % est.opciones.length;
                                menus[idx].querySelectorAll('button').forEach((b, bi) => b.classList.toggle('activo', bi === est.activo));
                                return;
                            }
                            if (e.key === 'Enter' || e.key === 'Tab') {
                                e.preventDefault();
                                aplicarOpcionCatalogo(idx, est.opciones[est.activo]);
                                return;
                            }
                            if (e.key === 'Escape') {
                                e.preventDefault();
                                cerrarMenu(idx);
                                return;
                            }
                        }
                    }
                    if (e.key === 'Backspace' && campo.value === '' && idx > 0) {
                        e.preventDefault();
                        campos[idx - 1].focus();
                    }
                });
            });

            document.getElementById('erBtnMenuTomo')?.addEventListener('mousedown', (e) => {
                e.preventDefault();
                if (estadoMenu[3].abierto) cerrarMenu(3);
                else { campos[3]?.focus(); actualizarMenu(3, campos[3]?.value || '', true); }
            });
            document.getElementById('erBtnMenuFracc')?.addEventListener('mousedown', (e) => {
                e.preventDefault();
                if (estadoMenu[5].abierto) cerrarMenu(5);
                else { campos[5]?.focus(); actualizarMenu(5, campos[5]?.value || '', true); }
            });

            btnUsarOriginal?.addEventListener('click', () => {
                if (archivoOriginalActual) {
                    cargarBloquesDesdeNombre(archivoOriginalActual);
                }
            });

            btnGuardar?.addEventListener('click', async () => {
                const id = inputRegId.value;
                const armado = obtenerNombreArmado();
                const partes = campos.map(c => String(c?.value || '').trim().toUpperCase());

                if (partes.some(p => p === '')) {
                    alertaValEl.textContent = 'Completa los 9 bloques de captura antes de guardar.';
                    alertaValEl.classList.remove('d-none');
                    return;
                }

                if (typeof CapturaReglas !== 'undefined' && typeof CapturaReglas.validarNombre === 'function') {
                    const resVal = CapturaReglas.validarNombre(armado, false, true);
                    if (!resVal.valido) {
                        alertaValEl.textContent = resVal.mensaje;
                        alertaValEl.classList.remove('d-none');
                        return;
                    }
                }

                btnGuardar.disabled = true;
                const htmlOrig = btnGuardar.innerHTML;
                btnGuardar.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1"></i>Guardando...';

                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
                    const resp = await fetch(endpointActual, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify({
                            id: id,
                            nombre_nuevo: armado + '.pdf',
                        }),
                    });
                    const data = await resp.json();
                    if (!resp.ok || !data.ok) {
                        throw new Error(data.mensaje || 'No se pudo guardar el cambio.');
                    }

                    if (typeof $ !== 'undefined') {
                        $('#modalEditarRenombreSellos').modal('hide');
                    }
                    if (typeof Swal !== 'undefined') {
                        await Swal.fire({
                            icon: 'success',
                            title: data.accion === 'validado' ? 'Guardado como Validado' : 'Guardado como Renombrado',
                            text: data.mensaje || 'Cambios aplicados correctamente.',
                            timer: 2000,
                            showConfirmButton: false,
                        });
                    } else {
                        alert(data.mensaje || 'Cambios guardados.');
                    }

                    if (typeof onSavedCallback === 'function') {
                        onSavedCallback(data);
                    } else {
                        window.location.reload();
                    }
                } catch (err) {
                    alertaValEl.textContent = err.message || 'Error al guardar los cambios.';
                    alertaValEl.classList.remove('d-none');
                } finally {
                    btnGuardar.disabled = false;
                    btnGuardar.innerHTML = htmlOrig;
                }
            });

            if (typeof $ !== 'undefined') {
                $('body').append($('#modalEditarRenombreSellos'));
                $('#modalEditarRenombreSellos').on('hidden.bs.modal', function () {
                    iframeEl.src = '';
                    cerrarMenu(3);
                    cerrarMenu(5);
                });
            }

            /**
             * API global reutilizable para abrir el modal de edición de renombre con las reglas de Estación de Captura.
             */
            window.abrirModalEditarRenombreSellos = function (opts = {}) {
                inputRegId.value = opts.id || '';
                archivoOriginalActual = opts.archivoOriginal || '';
                endpointActual = opts.endpoint || '{{ route("admin.analytics_sellos.reportes.editar_renombre") }}';
                onSavedCallback = typeof opts.onSaved === 'function' ? opts.onSaved : null;

                lblOriginalEl.textContent = archivoOriginalActual || '—';
                iframeEl.src = opts.urlPdf || '';
                if (linkNuevaPestanaEl) {
                    linkNuevaPestanaEl.href = opts.urlPdf || '#';
                }

                const nombreInicial = (opts.archivoNuevo && String(opts.archivoNuevo).trim() !== '')
                    ? opts.archivoNuevo
                    : archivoOriginalActual;
                cargarBloquesDesdeNombre(nombreInicial);

                if (typeof $ !== 'undefined') {
                    $('#modalEditarRenombreSellos').modal('show');
                }
            };
        })();
    </script>
@endonce
