/**
 * capturaProcesos.js
 * Módulo que encapsula los procesos de flujo de captura:
 * renombrado, duplicación, inconsistencias, movimiento, rotación y carga de lotes.
 */
const CapturaProcesos = (() => {
    function mostrarCargando(mensaje) {
        const modal = document.getElementById('modalProcesando');
        const lblMensaje = document.getElementById('lblProcesandoMensaje');
        if (modal && lblMensaje) {
            lblMensaje.innerText = mensaje;
            modal.classList.remove('hidden');
        }
        const boxVpn = document.getElementById('boxAccionVpnCargando');
        if (boxVpn) {
            const vpnConectado = !!(vpnDirHandle || vpnArchivosMapa || vpnServidorDirecto);
            boxVpn.classList.toggle('hidden', vpnConectado);
        }
    }

    function ocultarCargando() {
        const modal = document.getElementById('modalProcesando');
        if (modal) {
            modal.classList.add('hidden');
        }
        document.getElementById('boxAccionVpnCargando')?.classList.add('hidden');
    }

    function normalizarNombreBase(nombre) {
        return String(nombre || "")
            .replace(/\.pdf$/i, "")
            .replace(/-/g, "_")
            .trim();
    }

    /**
     * Reinicia el estado de captura para el PDF actual.
     * @param {object} ctx - Contexto de ejecución con referencias y estado.
     */
    function reiniciarCaptura(ctx) {
        ctx.accionEnEspera = "";
        const pdfActual = (ctx.listaPdfs && ctx.indiceActual >= 0) ? ctx.listaPdfs[ctx.indiceActual] : null;
        ctx.historialCapturas = pdfActual ? [normalizarNombreBase(pdfActual.nombre)] : [];
        ctx.pdfFueRenombrado = false;

        // Limpiar todos los inputs segmentados de Sellos y su preview
        document.querySelectorAll('.sello-seg').forEach(el => { el.value = ''; });
        if (typeof window.establecerBloqueoLibro === 'function') {
            window.establecerBloqueoLibro(false);
        }
        const previewEl = document.getElementById('lblPreviewNombreSellos');
        if (previewEl) previewEl.textContent = '—';

        ctx.txtNombre.value = "";
        ctx.txtNombre.classList.remove(
            "border-red-500",
            "border-green-500",
            "border-amber-500",
        );
        ctx.txtNombre.classList.add("border-gray-300", "dark:border-gray-600");

        // Aplicar delegación detectada automáticamente y bloquear campo Del. hasta nueva autorización
        if (typeof window.aplicarDelegacionDetectada === 'function') {
            window.aplicarDelegacionDetectada(ctx, false, false);
        }
        if (typeof window.ajustarTodosInputsDinamicos === 'function') {
            window.ajustarTodosInputsDinamicos();
        }

        // Disparar evento input para sincronizar estado y valor anterior
        ctx.txtNombre.dispatchEvent(new Event('input'));

        if (ctx.loteActualId) {
            const selloDel = document.getElementById('selloDel');
            const selloSecc = document.getElementById('selloSecc');
            const selloLibro = document.getElementById('selloLibro');
            if (selloDel && selloDel.readOnly && selloSecc && selloSecc.readOnly && selloLibro) selloLibro.focus();
            else if (selloDel && selloDel.readOnly && selloSecc) selloSecc.focus();
            else if (selloDel) selloDel.focus();
            else ctx.txtNombre.focus();
        }

        const lblCaptura = document.getElementById("lblCaptura");
        if (lblCaptura) {
            lblCaptura.innerText = "Primera captura";
            lblCaptura.className = "px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-900/50 text-sky-800 dark:text-sky-300 text-xs font-bold";
        }

        if (typeof window !== 'undefined' && typeof window.establecerModoInconsistenciaImagen === 'function') {
            window.establecerModoInconsistenciaImagen(false, true);
        }

        const btnRen = document.getElementById("btnRenombrar");
        if (btnRen) {
            btnRen.disabled = true;
            btnRen.innerHTML = '<i class="fa-solid fa-check mr-1"></i> Renombrar';
        }

        const btnDup = document.getElementById("btnDuplicar");
        if (btnDup) {
            btnDup.disabled = true;
            btnDup.innerHTML = "Duplicar";
        }

        // Restablecer el mensaje de estado según la regla activa
        if (ctx.lblEstado) {
            const esRegla1 = ctx.rbRegla1 && ctx.rbRegla1.checked;
            ctx.lblEstado.innerHTML = esRegla1
                ? "Ejemplo: 01_2024_123456 (Folio de 1 a 6 dígitos)"
                : "Ejemplo: 01_01_01_01_00_00_2011_0090_00";
        }
    }

    const IDS_INPUTS_SELLOS = [
        'selloDel',
        'selloSecc',
        'selloLibro',
        'selloTomo',
        'selloVol',
        'selloFracc',
        'selloAnio',
        'selloInscr',
        'selloBis',
    ];

    const NOMBRES_CAMPOS_SELLOS = [
        'Del',
        'Secc',
        'Libro',
        'Tomo',
        'Vol',
        'Fracc',
        'Año',
        'Inscr',
        'Bis',
    ];

    /**
     * Extrae los 9 segmentos de un nombre de archivo de Sellos (ej. 15_05_01_00_00_00_2000_0155_00).
     */
    function extraerSegmentosNombreSellos(nombre) {
        const limpio = normalizarNombreBase(nombre);
        const partes = limpio.split('_');
        if (partes.length === 9) {
            return partes;
        }
        if (partes.length > 9) {
            // Reconstruir cuando Tomo o Fracc tienen guiones bajos internos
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
        return null;
    }

    /**
     * Detecta qué índices de campo (0..8) son diferentes entre los PDFs del grupo con el mismo hash.
     */
    function detectarIndicesDiferentesGrupoHash(listaPdfs) {
        if (!Array.isArray(listaPdfs) || listaPdfs.length <= 1) return [];
        const matriz = listaPdfs.map(item => extraerSegmentosNombreSellos(item.nombre)).filter(Boolean);
        if (matriz.length <= 1) return [];
        const diferentes = [];
        for (let i = 0; i < 9; i++) {
            const base = (matriz[0][i] || '').toUpperCase();
            if (matriz.some(seg => (seg[i] || '').toUpperCase() !== base)) {
                diferentes.push(i);
            }
        }
        return diferentes;
    }

    /**
     * Si el PDF actual pertenece a un grupo de mismo hash, precarga automáticamente
     * en sus inputs correspondientes el número de registro (#selloInscr) Y cualquier
     * campo que sea diferente entre los PDFs del grupo (por ejemplo Año 2000 vs 2001),
     * resaltando visualmente las casillas que cambian para que el usuario las identifique al instante.
     */
    function precargarNumeroRegistroSiGrupoHash(ctx) {
        IDS_INPUTS_SELLOS.forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.classList.remove('ring-2', 'ring-amber-500', 'bg-amber-50', 'dark:bg-amber-950/40');
            }
        });

        if (!ctx.listaPdfs || ctx.listaPdfs.length <= 1) return;
        const actual = ctx.listaPdfs[ctx.indiceActual];
        if (!actual) return;

        const segsActual = extraerSegmentosNombreSellos(actual.nombre);
        const indicesDif = detectarIndicesDiferentesGrupoHash(ctx.listaPdfs);

        // Siempre llenar Inscr. (idx 7) y además cualquier campo que sea diferente entre los PDFs del mismo hash (ej. Año idx 6)
        const indicesALlenar = new Set([7, ...indicesDif]);

        indicesALlenar.forEach(idx => {
            const inputEl = document.getElementById(IDS_INPUTS_SELLOS[idx]);
            if (!inputEl) return;
            if ((idx === 1 || idx === 5) && inputEl.readOnly) return;
            let valorCampo = '';
            if (segsActual && segsActual[idx] !== undefined) {
                valorCampo = segsActual[idx];
            } else if (idx === 7 && actual.etiqueta_boton && !actual.es_sello_agregado) {
                const etqLimpia = String(actual.etiqueta_boton).trim();
                if (/^\d{1,4}$/.test(etqLimpia)) {
                    valorCampo = etqLimpia;
                }
            }
            if ((idx === 1 || idx === 2) && /^0\d{2,}$/.test(valorCampo)) {
                valorCampo = String(parseInt(valorCampo, 10)).padStart(2, '0');
            }
            if (idx === 3 && valorCampo.toUpperCase().includes('AUXILIAR')) {
                valorCampo = '00';
            }
            if (valorCampo !== '') {
                inputEl.value = valorCampo;
                if (indicesDif.includes(idx)) {
                    inputEl.classList.add('ring-2', 'ring-amber-500', 'bg-amber-50', 'dark:bg-amber-950/40');
                    inputEl.title = `Campo diferente en este grupo de mismo PDF (${NOMBRES_CAMPOS_SELLOS[idx]}: ${valorCampo})`;
                }
                inputEl.dispatchEvent(new Event("input"));
            }
        });
    }

    /**
     * Solicita autorización del supervisor para marcar como "eliminar" (solo en BD) un PDF duplicado
     * dentro de la barra de Mismo PDF.
     */
    async function eliminarPdfDeGrupoHash(ctx, idxEliminar) {
        if (!ctx.listaPdfs || ctx.listaPdfs.length <= 1 || idxEliminar < 0 || idxEliminar >= ctx.listaPdfs.length) return;
        const item = ctx.listaPdfs[idxEliminar];

        // Si es un sello agregado temporal que aún no se ha guardado en BD, quitarlo directamente sin pedir autorización
        if (item.es_sello_agregado) {
            ctx.listaPdfs.splice(idxEliminar, 1);
            if (ctx.listaPdfs.length === 0 || ctx.listaPdfs.every(p => p.capturado)) {
                invalidarPrefetchPendiente(ctx, false);
                ctx.listaPdfs = [];
                renderizarBarraGrupoHash(ctx);
                await cargarLoteDesdeServidor(ctx);
                return;
            }
            if (ctx.indiceActual >= ctx.listaPdfs.length) {
                ctx.indiceActual = ctx.listaPdfs.length - 1;
            } else if (idxEliminar < ctx.indiceActual) {
                ctx.indiceActual = Math.max(0, ctx.indiceActual - 1);
            }
            const nuevoAct = ctx.listaPdfs[ctx.indiceActual];
            ctx.loteActualId = nuevoAct.sesion_id || ctx.loteActualId;
            ctx.loteActualNombre = nuevoAct.nombre || ctx.loteActualNombre;
            renderizarBarraGrupoHash(ctx);
            reiniciarCaptura(ctx);
            precargarNumeroRegistroSiGrupoHash(ctx);
            return;
        }

        const autorizado = await ctx.solicitarPinMaestro(
            'Eliminar PDF',
            `Marcar como eliminar en BD el registro duplicado: ${item.nombre}`
        );
        if (!autorizado) return;

        const metaPdf = {
            sesion_id: item.sesion_id || null,
            indice_pdf_id: item.indice_pdf_id || null,
            ruta_origen: item.ruta_origen || item.ruta || '',
            archivo_original: item.nombre || '',
            nuevo_nombre: item.nombre || '',
            paginas: item.paginas || 1,
            hash: item.hash || null,
            hash_anterior: item.hash_anterior || item.hash || null,
            hash_nuevo: item.hash_nuevo || item.hash || null,
            mismo_hash: true,
            tipo_documento: item.tipo || 'sellos',
            delegacion_id: ctx.delSeleccionada ? ctx.delSeleccionada.id : null,
            detalles: `Marcado como eliminar en grupo de mismo hash (${item.nombre}) con autorización del supervisor.`,
        };

        mostrarCargando("Marcando registro como Eliminar en BD...");
        try {
            const resp = await CapturaArchivos.eliminar(
                ctx.dirSeleccionado ? ctx.dirSeleccionado.id : 'irec',
                item.ruta_origen || item.ruta,
                metaPdf
            );
            ocultarCargando();
            if (!resp || !resp.ok) {
                throw new Error((resp && resp.mensaje) || 'No se pudo marcar el registro como eliminar.');
            }

            // Remover el elemento eliminado de la lista local
            ctx.listaPdfs.splice(idxEliminar, 1);

            if (ctx.listaPdfs.length === 0 || ctx.listaPdfs.every(p => p.capturado)) {
                invalidarPrefetchPendiente(ctx, false);
                ctx.listaPdfs = [];
                renderizarBarraGrupoHash(ctx);
                await cargarLoteDesdeServidor(ctx);
                return;
            }

            if (ctx.indiceActual >= ctx.listaPdfs.length) {
                ctx.indiceActual = ctx.listaPdfs.length - 1;
            } else if (idxEliminar < ctx.indiceActual) {
                ctx.indiceActual = Math.max(0, ctx.indiceActual - 1);
            }

            const nuevoActivo = ctx.listaPdfs[ctx.indiceActual];
            ctx.loteActualId = nuevoActivo.sesion_id || ctx.loteActualId;
            ctx.loteActualNombre = nuevoActivo.nombre || ctx.loteActualNombre;

            renderizarBarraGrupoHash(ctx);
            reiniciarCaptura(ctx);
            precargarNumeroRegistroSiGrupoHash(ctx);
        } catch (err) {
            ocultarCargando();
            console.error("Error al marcar como eliminar:", err);
            ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
        }
    }

    /**
     * Renderiza la barra de botones cuando varios PDFs comparten el mismo hash
     * para permitir capturar múltiples nombres/registros viendo el mismo PDF,
     * mostrando los campos que difieren y un botón "×" para marcar como eliminar con autorización.
     */
    function renderizarBarraGrupoHash(ctx) {
        const barra = document.getElementById("barraGrupoHash");
        const cont = document.getElementById("contenedorBotonesHash");
        if (!barra || !cont) return;

        // Mantener #barraGrupoHash siempre visible cuando existe #btnAgregarSello (incluso bloqueado/grisáceo)
        const btnAgrEl = document.getElementById("btnAgregarSello");
        const tieneBtnAgregarSello = !!(btnAgrEl && !btnAgrEl.classList.contains("hidden"));

        if (!ctx.listaPdfs || ctx.listaPdfs.length === 0) {
            if (!tieneBtnAgregarSello) {
                barra.classList.add("hidden");
            } else {
                barra.classList.remove("hidden");
            }
            cont.innerHTML = "";
            cont.classList.remove("max-h-24", "overflow-y-auto", "pr-1");
            cont.style.maxHeight = "";
            cont.style.overflowY = "";
            return;
        }

        barra.classList.remove("hidden");
        cont.innerHTML = "";

        if (ctx.listaPdfs.length > 1) {
            const aviso = document.createElement("span");
            aviso.className = "inline-flex items-center gap-1 px-2 py-1 rounded-md bg-amber-100 dark:bg-amber-900/50 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 font-bold text-[11px] shrink-0";
            aviso.innerHTML = ctx.eleccionDuplicadoBloqueada
                ? '<i class="fa-solid fa-lock"></i> Seleccionado para conservar (el otro quedará como No considerado por criterio 02/12/2026):'
                : '<i class="fa-solid fa-code-branch"></i> Elige 1 para conservar (el otro quedará como No considerado por criterio 02/12/2026):';
            cont.appendChild(aviso);
        }

        // Activar scroll vertical compacto cuando hay varios sellos o sellos capturados con nombre completo
        const hayCapturados = ctx.listaPdfs.some(p => !!p.capturado);
        if (ctx.listaPdfs.length > 4 || (hayCapturados && ctx.listaPdfs.length > 2)) {
            cont.classList.add("max-h-24", "overflow-y-auto", "pr-1");
            cont.style.maxHeight = "6rem";
            cont.style.overflowY = "auto";
        } else {
            cont.classList.remove("max-h-24", "overflow-y-auto", "pr-1");
            cont.style.maxHeight = "";
            cont.style.overflowY = "";
        }

        const indicesDif = detectarIndicesDiferentesGrupoHash(ctx.listaPdfs);

        const seleccionarSello = (itemSel, idxSel, esRecaptura = false) => {
            if (ctx.listaPdfs.length > 1 && ctx.eleccionDuplicadoBloqueada && idxSel !== ctx.indiceActual) {
                return;
            }
            console.log(" Nombre del PDF seleccionado:", itemSel.nombre || null);
            console.log(
                " PDFs del grupo (mismo hash):",
                ctx.listaPdfs.map((p, i) => ({
                    orden: i + 1,
                    etiqueta: p.etiqueta_boton || String(i + 1).padStart(4, "0"),
                    nombre: p.nombre || null,
                    nombre_capturado: p.nombre_capturado || null,
                    indice_pdf_id: p.indice_pdf_id || null,
                    seleccionado: i === idxSel,
                }))
            );
            ctx.indiceActual = idxSel;
            if (ctx.listaPdfs.length > 1) {
                ctx.eleccionDuplicadoBloqueada = true;
            }
            ctx.loteActualId = itemSel.sesion_id || ctx.loteActualId;
            ctx.loteActualNombre = itemSel.nombre || ctx.loteActualNombre;
            renderizarBarraGrupoHash(ctx);
            reiniciarCaptura(ctx);
            precargarNumeroRegistroSiGrupoHash(ctx);
            if (esRecaptura && ctx.lblEstado) {
                const nomCap = itemSel.nombre_capturado || normalizarNombreBase(itemSel.nombre) || '';
                ctx.lblEstado.innerHTML = `<span class="text-amber-600 dark:text-amber-400 font-bold"><i class="fa-solid fa-rotate-left mr-1"></i>Re-capturando sello: ${nomCap}</span>`;
            }
        };

        ctx.listaPdfs.forEach((item, idx) => {
            const activo = idx === ctx.indiceActual;
            const bloqueadoPorEleccion = ctx.listaPdfs.length > 1 && !!ctx.eleccionDuplicadoBloqueada && !activo;
            const segs = extraerSegmentosNombreSellos(item.nombre);
            let etiqueta = item.etiqueta_boton || String(idx + 1).padStart(4, "0");

            // Si difieren en otros campos además de Inscr (por ejemplo Año 2000 vs 2001), mostrarlo en el badge
            const extrasDif = indicesDif
                .filter(i => i !== 7 && segs && segs[i] !== undefined)
                .map(i => `${NOMBRES_CAMPOS_SELLOS[i]}: ${segs[i]}`);
            if (extrasDif.length > 0) {
                etiqueta = `${etiqueta} (${extrasDif.join(' · ')})`;
            }

            const wrapper = document.createElement("div");
            const yaCapturado = !!item.capturado;
            const nombreCapturadoCompleto = item.nombre_capturado || normalizarNombreBase(item.nombre) || etiqueta;

            if (bloqueadoPorEleccion) {
                wrapper.className = "inline-flex items-center rounded-md font-mono text-xs bg-gray-200 dark:bg-gray-800 text-gray-400 dark:text-gray-500 border border-gray-300 dark:border-gray-700 opacity-60 overflow-hidden select-none";
            } else if (activo) {
                wrapper.className = yaCapturado
                    ? "inline-flex items-center rounded-md font-mono text-xs bg-emerald-600 text-white shadow ring-2 ring-emerald-400 overflow-hidden"
                    : "inline-flex items-center rounded-md font-mono text-xs bg-sky-600 text-white shadow ring-2 ring-sky-400 overflow-hidden";
            } else {
                wrapper.className = yaCapturado
                    ? "inline-flex items-center rounded-md font-mono text-xs bg-emerald-50 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-200 border border-emerald-400 dark:border-emerald-600 overflow-hidden"
                    : "inline-flex items-center rounded-md font-mono text-xs bg-white dark:bg-gray-800 text-indigo-800 dark:text-indigo-200 border border-indigo-300 dark:border-indigo-600 overflow-hidden";
            }

            const btn = document.createElement("button");
            btn.type = "button";
            if (bloqueadoPorEleccion) {
                btn.disabled = true;
                btn.className = "px-2.5 py-1 font-bold flex items-center gap-1.5 cursor-not-allowed line-through";
                btn.innerHTML = `<i class="fa-solid fa-ban text-[10px]"></i><span>${etiqueta}</span>`;
                btn.title = "No considerado: se marcará automáticamente por criterio 02/12/2026";
            } else {
                btn.className = "px-2.5 py-1 font-extrabold hover:opacity-90 transition flex items-center gap-1.5";
                btn.innerHTML = yaCapturado
                    ? `<i class="fa-solid fa-circle-check ${activo ? 'text-white' : 'text-emerald-600 dark:text-emerald-400'}"></i><span>${nombreCapturadoCompleto}</span>`
                    : `<span>${etiqueta}</span>`;
                btn.title = yaCapturado
                    ? `Capturado como: ${nombreCapturadoCompleto} (clic para re-capturar)`
                    : `Seleccionar ${item.nombre || etiqueta} para conservar`;
                btn.addEventListener("click", () => seleccionarSello(item, idx, yaCapturado));
            }

            wrapper.appendChild(btn);

            if (yaCapturado && !bloqueadoPorEleccion) {
                const btnRecapturar = document.createElement("button");
                btnRecapturar.type = "button";
                btnRecapturar.className = activo
                    ? "px-2 py-1 font-sans font-bold text-[11px] bg-emerald-700 hover:bg-amber-500 text-white border-l border-emerald-400/50 transition flex items-center gap-1"
                    : "px-2 py-1 font-sans font-bold text-[11px] bg-amber-100 hover:bg-amber-500 text-amber-800 hover:text-white dark:bg-amber-900/50 dark:text-amber-200 dark:hover:bg-amber-600 dark:hover:text-white border-l border-emerald-300 dark:border-emerald-700 transition flex items-center gap-1";
                btnRecapturar.innerHTML = '<i class="fa-solid fa-rotate-left text-[10px]"></i><span>Re-capturar</span>';
                btnRecapturar.title = `Volver a capturar ${nombreCapturadoCompleto}`;
                btnRecapturar.addEventListener("click", (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    seleccionarSello(item, idx, true);
                });
                wrapper.appendChild(btnRecapturar);
            }

            // En criterio 02/12/2026 no se muestra botón "×" de eliminar manual: el no elegido se elimina automáticamente
            cont.appendChild(wrapper);
        });

        // Botón compacto para desbloquear y volver a elegir cuál de las 2 copias conservar
        if (ctx.listaPdfs.length > 1 && ctx.eleccionDuplicadoBloqueada) {
            const btnCambiar = document.createElement("button");
            btnCambiar.type = "button";
            btnCambiar.className = "px-2 py-1 text-[11px] font-bold rounded-md bg-amber-500 hover:bg-amber-600 text-white shadow-sm transition flex items-center gap-1 shrink-0";
            btnCambiar.innerHTML = '<i class="fa-solid fa-rotate-left"></i><span>Cambiar elección</span>';
            btnCambiar.title = "Desbloquear para volver a elegir qué archivo conservar";
            btnCambiar.addEventListener("click", () => {
                ctx.eleccionDuplicadoBloqueada = false;
                renderizarBarraGrupoHash(ctx);
            });
            cont.appendChild(btnCambiar);
        }
    }

    /**
     * Agrega una nueva ranura de sello sobre el mismo PDF actual para registrar un sello adicional
     * (igual que cuando vienen varios PDFs con el mismo hash).
     */
    function agregarSelloAlPdfActual(ctx) {
        // Bloqueado temporalmente por criterio operativo 02/12/2026
        return;
        if (!ctx.listaPdfs || ctx.listaPdfs.length === 0) return;
        const pdfBase = ctx.listaPdfs[ctx.indiceActual] || ctx.listaPdfs[0];
        const cantAgregados = ctx.listaPdfs.filter(p => p.es_sello_agregado).length + 1;

        const nuevoSello = {
            sesion_id: pdfBase.sesion_id || ctx.loteActualId || null,
            indice_pdf_id: pdfBase.indice_pdf_id || null,
            ruta: pdfBase.ruta,
            ruta_origen: pdfBase.ruta_origen || pdfBase.ruta || '',
            nombre: '',
            nombre_base_pdf: pdfBase.nombre_base_pdf || pdfBase.nombre || '',
            etiqueta_boton: `+ Sello ${cantAgregados}`,
            paginas: pdfBase.paginas || 1,
            hash: pdfBase.hash || null,
            tipo: pdfBase.tipo || 'sellos',
            clasificacion: pdfBase.clasificacion || null,
            es_sello_agregado: true,
        };

        ctx.listaPdfs.push(nuevoSello);
        ctx.indiceActual = ctx.listaPdfs.length - 1;
        renderizarBarraGrupoHash(ctx);
        reiniciarCaptura(ctx);
        ctx.lblEstado.innerHTML = '<span class="text-indigo-600 dark:text-indigo-400 font-bold"><i class="fa-solid fa-plus-circle mr-1"></i> Nuevo sello sobre el mismo PDF: capture el nombre (se validará con doble captura).</span>';
        console.log("➕ Sello adicional agregado al grupo del PDF actual:", nuevoSello);
    }

    /**
     * Verifica si dos grupos de PDFs (arrays de items de listaPdfs) se solapan por hash, sesion_id o indice_pdf_id.
     */
    function gruposPdfSeSolapan(grupoA, grupoB) {
        if (!Array.isArray(grupoA) || !Array.isArray(grupoB) || grupoA.length === 0 || grupoB.length === 0) {
            return false;
        }
        const hashesA = new Set();
        const sesionesA = new Set();
        const indicesA = new Set();
        grupoA.forEach(item => {
            if (!item) return;
            const h1 = String(item.hash || '').trim().toLowerCase();
            const h2 = String(item.hash_anterior || '').trim().toLowerCase();
            if (h1) hashesA.add(h1);
            if (h2) hashesA.add(h2);
            if (item.sesion_id) sesionesA.add(String(item.sesion_id));
            if (item.indice_pdf_id) indicesA.add(String(item.indice_pdf_id));
        });
        return grupoB.some(item => {
            if (!item) return false;
            const h1 = String(item.hash || '').trim().toLowerCase();
            const h2 = String(item.hash_anterior || '').trim().toLowerCase();
            if ((h1 && hashesA.has(h1)) || (h2 && hashesA.has(h2))) return true;
            if (item.sesion_id && sesionesA.has(String(item.sesion_id))) return true;
            if (item.indice_pdf_id && indicesA.has(String(item.indice_pdf_id))) return true;
            return false;
        });
    }

    function revocarBlobSeguro(blobUrl) {
        if (!blobUrl || typeof blobUrl !== 'string' || !blobUrl.startsWith('blob:')) return;
        setTimeout(() => {
            try { URL.revokeObjectURL(blobUrl); } catch (_) {}
        }, 2000);
    }

    async function validarBlobPdf(blob) {
        if (!blob || !(blob instanceof Blob) || blob.size < 100) {
            return null;
        }
        try {
            const header = await blob.slice(0, 16).text();
            if (!header.includes('%PDF')) {
                return null;
            }
        } catch (_) {
            return null;
        }
        return blob.type === 'application/pdf' ? blob : new Blob([blob], { type: 'application/pdf' });
    }

    function blobMetaCoincideConPdf(meta, pdf) {
        if (!meta || !pdf) return false;
        const hMeta = String(meta.hash || '').trim().toLowerCase();
        const hPdf1 = String(pdf.hash || '').trim().toLowerCase();
        const hPdf2 = String(pdf.hash_anterior || '').trim().toLowerCase();
        if (hMeta && (hMeta === hPdf1 || hMeta === hPdf2)) return true;
        if (meta.indice_pdf_id && pdf.indice_pdf_id && String(meta.indice_pdf_id) === String(pdf.indice_pdf_id)) return true;
        if (meta.sesion_id && pdf.sesion_id && String(meta.sesion_id) === String(pdf.sesion_id)) return true;
        return false;
    }

    function limpiarVisorPdf(visor) {
        if (!visor) return;
        const prevBlob = visor.dataset.blobUrl || null;
        visor.onload = null;
        visor.dataset.blobUrl = "";
        visor.dataset.pdfId = "";
        visor.style.transform = "none";
        visor.dataset.rotation = "0";
        if (visor.src !== 'about:blank') {
            visor.src = "about:blank";
        }
        if (prevBlob) {
            revocarBlobSeguro(prevBlob);
        }
    }

    function montarBlobEnVisor(ctx, visor, blobUrl, pdf, miCargaSeq, alCargar = null) {
        if (!visor || miCargaSeq !== ctx.cargaPdfSeq) {
            revocarBlobSeguro(blobUrl);
            return;
        }
        const prevBlob = (visor.dataset.blobUrl && visor.dataset.blobUrl !== blobUrl) ? visor.dataset.blobUrl : null;
        const pdfIdTag = String((pdf && (pdf.indice_pdf_id || pdf.sesion_id || pdf.nombre)) || '');
        const asignarSrc = () => {
            if (miCargaSeq !== ctx.cargaPdfSeq) {
                revocarBlobSeguro(blobUrl);
                return;
            }
            visor.dataset.blobUrl = blobUrl;
            visor.dataset.pdfId = pdfIdTag;
            visor.style.transform = "none";
            visor.dataset.rotation = "0";
            let listoLlamado = false;
            const finalizar = () => {
                if (listoLlamado || miCargaSeq !== ctx.cargaPdfSeq) return;
                listoLlamado = true;
                visor.onload = null;
                ocultarCargando();
                if (typeof alCargar === 'function') alCargar();
            };
            visor.onload = finalizar;
            visor.src = blobUrl;
            if (typeof window.sincronizarPaginasDesdeBlob === 'function') {
                window.sincronizarPaginasDesdeBlob(blobUrl);
            }
            // Fallback por si el visor PDF nativo no dispara onload en blob:
            setTimeout(finalizar, 900);
            if (prevBlob) {
                revocarBlobSeguro(prevBlob);
            }
        };

        // Forzar reinicio limpio del plugin PDF de Chrome/Edge si ya tenía otro documento montado
        if (prevBlob || (visor.src && visor.src !== 'about:blank')) {
            visor.onload = null;
            visor.src = "about:blank";
            requestAnimationFrame(asignarSrc);
        } else {
            asignarSrc();
        }
    }

    function invalidarPrefetchPendiente(ctx, conservarColaSiValida = false) {
        ctx.prefetchSeq = (ctx.prefetchSeq || 0) + 1;
        if (ctx.timerPrefetch) {
            clearTimeout(ctx.timerPrefetch);
            ctx.timerPrefetch = null;
        }
        if (!conservarColaSiValida && ctx.colaPrefetch) {
            if (ctx.colaPrefetch.blobUrl) {
                revocarBlobSeguro(ctx.colaPrefetch.blobUrl);
            }
            ctx.colaPrefetch = null;
        }
    }

    /**
     * Precarga en segundo plano el 2.º PDF que trabajará el capturista (reservándolo en archivos_sesiones
     * y descargando su Blob PDF en memoria) para que el cambio al terminar el actual sea instantáneo.
     * Aplica un retraso escalonado aleatorio (6–14 s) cuando se llama automáticamente para evitar que
     * 15+ capturistas disparen 30 descargas simultáneas al iniciar turno.
     */
    async function precargarSiguientePdfEnSegundoPlano(ctx, datosPrefetchExistentes = null, sinRetraso = false) {
        if (typeof window !== 'undefined' && window.MODO_OPERACION_CAPTURA === 'muestreo') return;
        if (ctx.colaPrefetch && ctx.colaPrefetch.resp) return;
        if (ctx.precargandoEnCurso) return;

        if (!datosPrefetchExistentes && !sinRetraso) {
            if (ctx.timerPrefetch) {
                clearTimeout(ctx.timerPrefetch);
                ctx.timerPrefetch = null;
            }
            const seqProgramado = ctx.prefetchSeq || 0;
            const delayMs = 1200 + Math.floor(Math.random() * 1300);
            ctx.timerPrefetch = setTimeout(() => {
                ctx.timerPrefetch = null;
                if ((ctx.prefetchSeq || 0) !== seqProgramado) return;
                precargarSiguientePdfEnSegundoPlano(ctx, null, true);
            }, delayMs);
            return;
        }

        const miSeq = ctx.prefetchSeq || 0;
        const grupoActualSnapshot = Array.isArray(ctx.listaPdfs) ? ctx.listaPdfs.slice() : [];
        const excluirHash = grupoActualSnapshot
            .map(p => String((p && (p.hash || p.hash_anterior)) || '').trim())
            .find(h => h !== '') || '';
        const excluirSesionIds = grupoActualSnapshot
            .map(p => p && p.sesion_id ? String(p.sesion_id) : '')
            .filter(id => id !== '');

        ctx.precargandoEnCurso = true;
        try {
            const dirId = ctx.dirSeleccionado ? ctx.dirSeleccionado.id : 'irec';
            const resp = datosPrefetchExistentes || await CapturaArchivos.buscarPdf(dirId, null, {
                prefetch: true,
                excluir_hash: excluirHash,
                excluir_sesion_ids: excluirSesionIds,
            });
            if ((ctx.prefetchSeq || 0) !== miSeq) {
                return;
            }
            if (!resp || !resp.ok || !Array.isArray(resp.archivos) || resp.archivos.length === 0) {
                return;
            }
            // Descartar si el prefetch devolvió el mismo grupo/hash que ya está en pantalla o sin pendientes
            if (
                gruposPdfSeSolapan(ctx.listaPdfs, resp.archivos) ||
                gruposPdfSeSolapan(grupoActualSnapshot, resp.archivos) ||
                !resp.archivos.some(p => !p.capturado)
            ) {
                return;
            }

            let blobUrl = null;
            const primerPdf = resp.archivos.find(p => !p.capturado) || resp.archivos[0];
            try {
                let blobRaw = null;
                if ((vpnDirHandle || vpnArchivosMapa) && primerPdf.ruta_origen) {
                    blobRaw = await leerPdfDesdeCarpetaVpn(primerPdf.ruta_origen);
                }
                if (!blobRaw) {
                    const url = CapturaArchivos.urlVerPdf(dirId, primerPdf.ruta);
                    const rBlob = await fetch(url, { credentials: 'same-origin' });
                    if (rBlob.ok) {
                        blobRaw = await rBlob.blob();
                    }
                }
                const blobValido = await validarBlobPdf(blobRaw);
                if (blobValido) {
                    blobUrl = URL.createObjectURL(blobValido);
                }
            } catch (eBlob) {
                console.warn("No se pudo pre-descargar el Blob del 2.º PDF en segundo plano:", eBlob);
            }

            if ((ctx.prefetchSeq || 0) !== miSeq || gruposPdfSeSolapan(ctx.listaPdfs, resp.archivos)) {
                if (blobUrl) {
                    revocarBlobSeguro(blobUrl);
                }
                return;
            }

            ctx.colaPrefetch = {
                resp,
                blobUrl,
                meta: primerPdf ? {
                    indice_pdf_id: primerPdf.indice_pdf_id || null,
                    sesion_id: primerPdf.sesion_id || null,
                    hash: primerPdf.hash || primerPdf.hash_anterior || null,
                } : null,
            };
            console.log(
                "⚡ [2.º PDF en sesión listo en segundo plano]:",
                resp.archivos.map(a => a.nombre)
            );
        } catch (err) {
            console.warn("Aviso en precarga de 2.º PDF:", err);
        } finally {
            ctx.precargandoEnCurso = false;
        }
    }

    /**
     * Carga el PDF actual en el iframe visor.
     * @param {object} ctx - Contexto de ejecución.
     */
    function cargarPdfActual(ctx) {
        // Secuencia monotónica para descartar cualquier descarga/VPN lenta de un PDF anterior
        const miCargaSeq = (ctx.cargaPdfSeq = (ctx.cargaPdfSeq || 0) + 1);
        if (ctx.abortPdfFetch) {
            try { ctx.abortPdfFetch.abort(); } catch (_) {}
            ctx.abortPdfFetch = null;
        }

        const visor = document.getElementById("pdfViewer");
        renderizarBarraGrupoHash(ctx);
        if (ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) {
            ctx.lblEstado.innerHTML =
                '<span class="text-gray-500">No hay más PDFs en este lote</span>';
            limpiarVisorPdf(visor);
            return;
        }
        if (ctx.indiceActual >= ctx.listaPdfs.length) {
            ctx.indiceActual = ctx.listaPdfs.length - 1;
        }

        const pdf = ctx.listaPdfs[ctx.indiceActual];
        const url = CapturaArchivos.urlVerPdf(ctx.dirSeleccionado.id, pdf.ruta);

        // Sincronizar página inicial e indicador de hash si este PDF ya fue rotado
        if (ctx.nudPagina) {
            ctx.nudPagina.value = "1";
            ctx.nudPagina.max = String(Math.max(1, parseInt(pdf.paginas || 1, 10)));
        }
        const lblTotPag = document.getElementById("lblTotalPaginasVisor");
        if (lblTotPag) {
            lblTotPag.textContent = `/ ${Math.max(1, parseInt(pdf.paginas || 1, 10))}`;
        }
        if (typeof window.mostrarResumenHashRotacion === 'function') {
            if (pdf.hash_nuevo && pdf.hash_anterior && pdf.hash_nuevo !== pdf.hash_anterior) {
                window.mostrarResumenHashRotacion({
                    pagina: 1,
                    grados: 90,
                    direccion: 'rotado en sesión',
                    hash_anterior: pdf.hash_anterior,
                    hash_nuevo: pdf.hash_nuevo,
                    total_grupo: ctx.listaPdfs.length || 1,
                });
            } else {
                window.mostrarResumenHashRotacion(null);
            }
        }

        console.log(' Nombre del PDF:', pdf.nombre || null);
        if (ctx.listaPdfs.length > 1) {
            console.log(
                ' Grupo de PDFs extraídos (mismo hash):',
                ctx.listaPdfs.map((p, i) => `${i + 1}. ${p.nombre}${i === ctx.indiceActual ? ' [ACTIVO]' : ''}`)
            );
        }
        console.log(' Registro PDF obtenido para captura:', {
            sesion_id: pdf.sesion_id || ctx.loteActualId || null,
            indice_pdf_id: pdf.indice_pdf_id || null,
            nombre_archivo: pdf.nombre || null,
            ruta_origen: pdf.ruta_origen || pdf.ruta || null,
            paginas: pdf.paginas || null,
            hash: pdf.hash || null,
            tipo: pdf.tipo || 'sellos',
            clasificacion: pdf.clasificacion || null,
            delegacion: ctx.delSeleccionada || null,
        });

        // Si el Blob ya fue pre-descargado en segundo plano Y corresponde exactamente a este PDF, montarlo con refresco limpio
        const blobPre = ctx.blobPrecargadoActual || null;
        const metaPre = ctx.blobPrecargadoMeta || null;
        ctx.blobPrecargadoActual = null;
        ctx.blobPrecargadoMeta = null;

        if (blobPre && (!metaPre || blobMetaCoincideConPdf(metaPre, pdf))) {
            montarBlobEnVisor(ctx, visor, blobPre, pdf, miCargaSeq);
            reiniciarCaptura(ctx);
            precargarNumeroRegistroSiGrupoHash(ctx);
            const pfPend = ctx.pendingPrefetchData || null;
            ctx.pendingPrefetchData = null;
            precargarSiguientePdfEnSegundoPlano(ctx, pfPend);
            return;
        } else if (blobPre) {
            revocarBlobSeguro(blobPre);
        }

        // Limpiar de inmediato el visor para que NUNCA quede el PDF anterior visible mientras descarga el nuevo
        limpiarVisorPdf(visor);

        mostrarCargando((vpnDirHandle || vpnArchivosMapa || vpnServidorDirecto) ? "Cargando PDF vía conexión directa (VPN)..." : "Cargando PDF...");
        const boxVpnCargando = document.getElementById('boxAccionVpnCargando');
        if (boxVpnCargando) {
            if (!vpnDirHandle && !vpnArchivosMapa && !vpnServidorDirecto) {
                boxVpnCargando.classList.remove('hidden');
            } else {
                boxVpnCargando.classList.add('hidden');
            }
        }

        // Si el usuario activó Conexión Directa (VPN), leerlo directo desde su carpeta compartida
        // creando un Blob anónimo (sin exponer nunca el nombre del PDF); si falla o no está activo, usar Stellum.
        const abortCtrl = new AbortController();
        ctx.abortPdfFetch = abortCtrl;

        const obtenerBlobPdf = async () => {
            // Si este PDF fue rotado en esta sesión, usar primero el Blob rotado en memoria
            const claveRot = pdf.indice_pdf_id ? String(pdf.indice_pdf_id) : (pdf.ruta || '');
            if (claveRot && vpnBlobsRotados.has(claveRot)) {
                console.log('🔌 [Conexión PDF] Conectado a: Memoria local (PDF rotado en sesión)');
                return vpnBlobsRotados.get(claveRot);
            }
            if ((vpnDirHandle || vpnArchivosMapa) && pdf.ruta_origen) {
                const blobVpn = await leerPdfDesdeCarpetaVpn(pdf.ruta_origen);
                const blobVpnValido = await validarBlobPdf(blobVpn);
                if (blobVpnValido) {
                    console.log('🔌 [Conexión PDF] Conectado a: VPN Directo (Carpeta de red / PC)');
                    return blobVpnValido;
                }
            }
            const urlFinal = vpnForzarStellum ? `${url}&forzar_stellum=1` : url;
            const response = await fetch(urlFinal, { credentials: 'same-origin', signal: abortCtrl.signal });
            if (!response.ok) {
                const txt = await response.text().catch(() => '');
                throw new Error(`HTTP ${response.status}: ${txt || 'El archivo no se encuentra o no es accesible.'}`);
            }
            const origenHeader = response.headers.get('X-Pdf-Origen') || 'stellum-remoto';
            const etiquetaOrigen = origenHeader === 'vpn-servidor'
                ? 'VPN Directo (Servidor)'
                : (origenHeader === 'stellum-cache-ssd' ? 'Stellum (Caché SSD)' : 'Stellum (Servidor remoto)');
            console.log(`🔌 [Conexión PDF] Conectado a: ${etiquetaOrigen}`);
            if (origenHeader === 'vpn-servidor' && !vpnServidorDirecto) {
                vpnServidorDirecto = true;
                actualizarUiEstadoVpn();
            }
            const blobHttp = await response.blob();
            const blobHttpValido = await validarBlobPdf(blobHttp);
            if (!blobHttpValido) {
                throw new Error('La respuesta recibida no contiene un PDF válido (archivo vacío o dañado).');
            }
            return blobHttpValido;
        };

        obtenerBlobPdf()
            .then(blob => {
                // Descartar si mientras descargaba (latencia VPN/red) el usuario ya avanzó a otro PDF
                if (miCargaSeq !== ctx.cargaPdfSeq) {
                    return;
                }
                const blobUrl = URL.createObjectURL(blob);
                montarBlobEnVisor(ctx, visor, blobUrl, pdf, miCargaSeq);

                reiniciarCaptura(ctx);
                precargarNumeroRegistroSiGrupoHash(ctx);
                const pfPendiente = ctx.pendingPrefetchData || null;
                ctx.pendingPrefetchData = null;
                precargarSiguientePdfEnSegundoPlano(ctx, pfPendiente);
            })
            .catch(async err => {
                if (miCargaSeq !== ctx.cargaPdfSeq) {
                    return;
                }
                if (err && err.name === 'AbortError') {
                    return; // Cancelado intencionalmente al cambiar a VPN Directo o cambiar de PDF
                }
                ocultarCargando();
                console.error(" No se pudo cargar el PDF:", err);

                // Si no está conectado por VPN directo, sugerir activar la conexión directa al servidor vía VPN
                if (!vpnDirHandle && !vpnArchivosMapa && !vpnServidorDirecto) {
                    const conectarDirecto = await ctx.solicitarConfirmacion(
                        "No se pudo ver el PDF con Stellum",
                        "No se pudo cargar el documento desde Stellum. ¿Deseas activar la conexión directa por VPN?",
                        "fa-network-wired",
                        "text-sky-500"
                    );
                    if (conectarDirecto) {
                        toggleConexionDirectaVpn(ctx, true);
                        return;
                    }
                }

                // Mostrar modal de confirmación si el usuario prefirió no usar VPN o sigue sin encontrarse
                const pasarSiguiente = await ctx.solicitarConfirmacion(
                    "Archivo no encontrado",
                    "No se pudo leer o encontrar el documento actual. ¿Desea pasar al siguiente?",
                    "fa-triangle-exclamation",
                    "text-red-500"
                );
                if (pasarSiguiente) {
                    invalidarPrefetchPendiente(ctx, false);
                    ctx.listaPdfs = [];
                    renderizarBarraGrupoHash(ctx);
                    cargarLoteDesdeServidor(ctx);
                } else {
                    ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
                }
            });
    }

    /**
     * Remueve el archivo actual de la cola y avanza al siguiente,
     * o busca un nuevo lote si se terminó.
     * @param {object} ctx - Contexto de ejecución.
     */
    async function avanzarSiguiente(ctx) {
        const anterior = ctx.listaPdfs[ctx.indiceActual] || null;
        const grupoAnterior = Array.isArray(ctx.listaPdfs) ? ctx.listaPdfs.slice() : [];

        // Si hay múltiples registros en el mismo PDF (mismo hash o sellos agregados):
        // NO eliminar el badge capturado; marcarlo con palomita (capturado = true) para que pueda volver a capturarse si lo necesita,
        // y pasar al siguiente PDF físico únicamente cuando TODOS estén marcados como capturados.
        if (ctx.listaPdfs.length > 1 && anterior) {
            anterior.capturado = true;

            // Buscar el siguiente registro pendiente (!capturado) dentro del mismo PDF
            let siguienteIdx = -1;
            for (let offset = 1; offset <= ctx.listaPdfs.length; offset++) {
                const candIdx = (ctx.indiceActual + offset) % ctx.listaPdfs.length;
                if (!ctx.listaPdfs[candIdx].capturado) {
                    siguienteIdx = candIdx;
                    break;
                }
            }

            if (siguienteIdx !== -1) {
                ctx.indiceActual = siguienteIdx;
                const siguiente = ctx.listaPdfs[ctx.indiceActual];
                ctx.loteActualId = siguiente.sesion_id || ctx.loteActualId;
                ctx.loteActualNombre = siguiente.nombre || ctx.loteActualNombre;
                renderizarBarraGrupoHash(ctx);
                reiniciarCaptura(ctx);
                precargarNumeroRegistroSiGrupoHash(ctx);
                console.log(" Nombre del PDF:", siguiente.nombre || siguiente.etiqueta_boton || null);
                return;
            }

            // Todos los registros del grupo de mismo PDF ya tienen palomita -> avanzar al siguiente PDF físico
            ctx.listaPdfs = [];
        } else {
            ctx.listaPdfs.splice(ctx.indiceActual, 1);
        }

        // Si se publicó una nueva versión del documento de reglas mientras el capturista trabajaba,
        // mostrar el modal obligatorio de aceptación antes de pasar al siguiente PDF físico
        if (typeof window.verificarDocumentoReglasPendiente === 'function') {
            try {
                await window.verificarDocumentoReglasPendiente();
            } catch (_) {}
        }

        if (ctx.listaPdfs.length > 0) {
            if (ctx.indiceActual >= ctx.listaPdfs.length) {
                ctx.indiceActual = 0;
            }
            const siguiente = ctx.listaPdfs[ctx.indiceActual];
            ctx.loteActualId = siguiente.sesion_id || ctx.loteActualId;
            ctx.loteActualNombre = siguiente.nombre || ctx.loteActualNombre;
            cargarPdfActual(ctx);
        } else {
            // Invalidar cualquier prefetch en vuelo del PDF recién terminado
            invalidarPrefetchPendiente(ctx, true);
            renderizarBarraGrupoHash(ctx);
            // Si ya tenemos el 2.º PDF precargado en sesión y memoria, promoverlo al instante
            // verificando que NO se solape por hash/sesión/índice con ningún registro del grupo recién terminado
            if (ctx.colaPrefetch && ctx.colaPrefetch.resp && Array.isArray(ctx.colaPrefetch.resp.archivos) && ctx.colaPrefetch.resp.archivos.length > 0) {
                const pre = ctx.colaPrefetch;
                ctx.colaPrefetch = null;
                const resp = pre.resp;
                const esMismoQueAnterior = gruposPdfSeSolapan(grupoAnterior, resp.archivos);
                const idxPendientePre = resp.archivos.findIndex(p => !p.capturado);
                if (!esMismoQueAnterior && idxPendientePre !== -1) {
                    if (resp.delegacion) {
                        ctx.delSeleccionada = resp.delegacion;
                        localStorage.setItem('val_ultima_delegacion_id', resp.delegacion.id);
                        localStorage.setItem('val_delegacion_nombre', resp.delegacion.nombre);
                        localStorage.setItem('val_delegacion_clave', resp.delegacion.clave);
                    }
                    ctx.eleccionDuplicadoBloqueada = false;
                    ctx.listaPdfs = resp.archivos;
                    ctx.indiceActual = idxPendientePre;
                    const itemPreActivo = ctx.listaPdfs[idxPendientePre] || resp.archivos[0];
                    ctx.loteActualId = (itemPreActivo && itemPreActivo.sesion_id) ? itemPreActivo.sesion_id : resp.lote_id;
                    ctx.loteActualNombre = (itemPreActivo && itemPreActivo.nombre) ? itemPreActivo.nombre : resp.lote;
                    ctx.loteRutaRelativa = resp.ruta_relativa;
                    ctx.blobPrecargadoActual = pre.blobUrl || null;
                    ctx.blobPrecargadoMeta = pre.meta || null;
                    const nombreDelFinal = ctx.delSeleccionada ? ctx.delSeleccionada.nombre : 'Delegación';
                    ctx.lblTotalPdf.innerText = `${nombreDelFinal}`;
                    cargarPdfActual(ctx);
                    return;
                }
                if (pre.blobUrl) {
                    revocarBlobSeguro(pre.blobUrl);
                }
            }
            await cargarLoteDesdeServidor(ctx);
        }
    }

    /**
     * Valida el texto ingresado en el input de captura según la regla activa.
     * @param {object} ctx - Contexto de ejecución.
     * @returns {boolean} true si el formato es correcto, false en caso contrario.
     */
    function validarInput(ctx) {
        if (!ctx.delSeleccionada) {
            const delId = localStorage.getItem("val_ultima_delegacion_id");
            const delClave = localStorage.getItem("val_delegacion_clave");
            const delNombre = localStorage.getItem("val_delegacion_nombre");

            if (delId) {
                ctx.delSeleccionada = {
                    id: delId,
                    clave: delClave,
                    nombre: delNombre,
                };
            } else {
                ctx.lblEstado.innerHTML =
                    '<span class="text-red-500 font-bold"><i class="fa-solid fa-triangle-exclamation"></i> Seleccione una delegación primero</span>';
                ctx.txtNombre.classList.add("border-red-500");
                ctx.txtNombre.classList.remove(
                    "border-green-500",
                    "border-gray-300",
                );
                return false;
            }
        }

        const val = ctx.txtNombre.value.trim();
        const prefijo = ctx.delSeleccionada ? ctx.delSeleccionada.clave + "_" : "";

        if (val === "" || val === prefijo) {
            ctx.txtNombre.classList.remove(
                "border-red-500",
                "border-green-500",
                "border-amber-500",
            );
            ctx.txtNombre.classList.add(
                "border-gray-300",
                "dark:border-gray-600",
            );
            ctx.lblEstado.innerHTML = ctx.rbRegla1.checked
                ? "Ejemplo: 01_2024_123456 (Folio de 1 a 6 dígitos)"
                : "Ejemplo: 01_01_01_01_00_00_2011_0090_00";

            const btnRen0 = document.getElementById("btnRenombrar");
            const btnDup0 = document.getElementById("btnDuplicar");
            if (btnRen0) btnRen0.disabled = true;
            if (btnDup0) btnDup0.disabled = true;
            return false;
        }

        const resultado = CapturaReglas.validarNombre(
            val,
            ctx.rbRegla1.checked,
            ctx.rbRegla2.checked,
            ctx.delSeleccionada.clave,
            ctx.delSeleccionada.nombre,
            ctx.catalogoAnios,
        );

        if (resultado.valido) {
            // En Duplicar se mantiene validación inmediata de confirmación;
            // en Renombrar (segunda captura) se permite capturar libremente para validar al enviar
            // contra la primera captura o contra el nombre original.
            if (ctx.accionEnEspera === "Duplicar") {
                const primerCaptura = ctx.historialCapturas[1] || "";
                if (val.toLowerCase() !== primerCaptura.toLowerCase()) {
                    ctx.lblEstado.innerHTML = `<span class="text-amber-500 font-bold"><i class="fa-solid fa-triangle-exclamation"></i> No coincide con la primera captura</span>`;
                    ctx.txtNombre.classList.remove(
                        "border-green-500",
                        "border-red-500",
                    );
                    ctx.txtNombre.classList.add("border-amber-500");
                    const btnRen1 = document.getElementById("btnRenombrar");
                    const btnDup1 = document.getElementById("btnDuplicar");
                    if (btnRen1) btnRen1.disabled = true;
                    if (btnDup1) btnDup1.disabled = true;
                    return false;
                } else {
                    ctx.lblEstado.innerHTML = `<span class="text-green-600 dark:text-green-400 font-bold">La confirmación coincide ✅</span>`;
                    ctx.txtNombre.classList.add("border-green-500");
                    ctx.txtNombre.classList.remove(
                        "border-red-500",
                        "border-amber-500",
                        "border-gray-300",
                        "dark:border-gray-600",
                    );
                }
            } else if (ctx.accionEnEspera === "Renombrar") {
                ctx.lblEstado.innerHTML = `<span class="text-amber-600 dark:text-amber-400 font-bold">Segunda captura lista para validar</span>`;
                ctx.txtNombre.classList.add("border-amber-500");
                ctx.txtNombre.classList.remove(
                    "border-red-500",
                    "border-green-500",
                    "border-gray-300",
                    "dark:border-gray-600",
                );
            } else {
                ctx.lblEstado.innerHTML = `<span class="text-green-600 dark:text-green-400 font-bold">${resultado.mensaje}</span>`;
                ctx.txtNombre.classList.add("border-green-500");
                ctx.txtNombre.classList.remove(
                    "border-red-500",
                    "border-amber-500",
                    "border-gray-300",
                    "dark:border-gray-600",
                );
            }

            const btnRenOk = document.getElementById("btnRenombrar");
            const btnDupOk = document.getElementById("btnDuplicar");
            const bloqPorIncImg = (typeof window !== 'undefined' && !!window.INCONSISTENCIA_IMAGEN_EN_CAPTURA);
            if (bloqPorIncImg) {
                if (btnRenOk) btnRenOk.disabled = true;
                if (btnDupOk) btnDupOk.disabled = true;
            } else if (ctx.accionEnEspera === "Renombrar") {
                if (btnRenOk) btnRenOk.disabled = false;
                if (btnDupOk) btnDupOk.disabled = true;
            } else if (ctx.accionEnEspera === "Duplicar") {
                if (btnRenOk) btnRenOk.disabled = true;
                if (btnDupOk) btnDupOk.disabled = false;
            } else {
                if (btnRenOk) btnRenOk.disabled = false;
                if (btnDupOk) btnDupOk.disabled = false;
            }
            return true;
        } else {
            ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold"><i class="fa-solid fa-triangle-exclamation"></i> ${resultado.mensaje}</span>`;
            ctx.txtNombre.classList.remove(
                "border-green-500",
                "border-amber-500",
            );
            ctx.txtNombre.classList.add("border-red-500");
            const btnRenErr = document.getElementById("btnRenombrar");
            const btnDupErr = document.getElementById("btnDuplicar");
            if (btnRenErr) btnRenErr.disabled = true;
            if (btnDupErr) btnDupErr.disabled = true;
            return false;
        }
    }

    /**
     * Busca un lote libre en el servidor y lo asigna al estado del contexto.
     * @param {object} ctx - Contexto de ejecución.
     */
    async function cargarLoteDesdeServidor(ctx) {
        const miLoteSeq = (ctx.buscandoLoteSeq = (ctx.buscandoLoteSeq || 0) + 1);
        invalidarPrefetchPendiente(ctx, false);
        limpiarVisorPdf(document.getElementById("pdfViewer"));
        if (!ctx.dirSeleccionado) {
            ctx.dirSeleccionado = { id: 'irec', nombre: 'IREC', reglas: ['Regla2'] };
        }

        const delegacionId = ctx.delSeleccionada ? ctx.delSeleccionada.id : null;
        const nombreDel = ctx.delSeleccionada ? ctx.delSeleccionada.nombre : "Búsqueda Automática";

        ctx.lblTotalPdf.innerText = `${nombreDel} - Buscando PDF...`;
        ctx.lblEstado.innerHTML = '<span class="text-blue-500"><i class="fa-solid fa-spinner fa-spin mr-1"></i> Buscando PDF libre...</span>';
        mostrarCargando("Buscando PDF libre...");

        try {
            const resp = await CapturaArchivos.buscarPdf(
                ctx.dirSeleccionado.id,
                delegacionId,
            );
            if (miLoteSeq !== ctx.buscandoLoteSeq) {
                return;
            }
            console.log(' Respuesta /captura/buscar-pdf:', resp);
            if (!resp.ok) {
                ocultarCargando();
                ctx.lblTotalPdf.innerText =
                    resp.mensaje || "Sin archivos PDF disponibles";
                ctx.lblEstado.innerHTML =
                    `<span class="text-red-500 font-bold"><i class="fa-solid fa-triangle-exclamation"></i> ${resp.mensaje || 'No hay más PDFs'}</span>`;
                document.getElementById("pdfViewer").src = "about:blank";
                return;
            }

            // Si el servidor envió automáticamente a inconsistencias uno o más archivos con "N-" (posible boleta),
            // indicarlo únicamente dentro del modal de carga y continuar cargando el siguiente PDF sin ventanas aparte.
            if (resp.auto_inconsistencias && resp.auto_inconsistencias > 0) {
                mostrarCargando(
                    resp.auto_inconsistencias_mensaje ||
                    'Se envió automáticamente a inconsistencias un archivo mal. Cargando siguiente PDF...'
                );
                await new Promise(resolve => setTimeout(resolve, 1400));
            }

            if (resp.delegacion) {
                ctx.delSeleccionada = resp.delegacion;
                localStorage.setItem('val_ultima_delegacion_id', resp.delegacion.id);
                localStorage.setItem('val_delegacion_nombre', resp.delegacion.nombre);
                localStorage.setItem('val_delegacion_clave', resp.delegacion.clave);
            }

            ctx.loteRutaRelativa = resp.ruta_relativa;
            ctx.eleccionDuplicadoBloqueada = false;
            ctx.listaPdfs = resp.archivos || [];

            // Si algunos registros del grupo con mismo hash ya fueron capturados antes de recargar,
            // posicionar automáticamente en el primer registro pendiente (!capturado) conservando los demás con palomita
            const idxPendiente = ctx.listaPdfs.findIndex(p => !p.capturado);
            ctx.indiceActual = idxPendiente !== -1 ? idxPendiente : 0;
            const itemActivo = ctx.listaPdfs[ctx.indiceActual] || null;
            ctx.loteActualId = (itemActivo && itemActivo.sesion_id) ? itemActivo.sesion_id : resp.lote_id;
            ctx.loteActualNombre = (itemActivo && itemActivo.nombre) ? itemActivo.nombre : resp.lote;

            const nombreDelFinal = ctx.delSeleccionada ? ctx.delSeleccionada.nombre : 'Delegación';
            if (resp.modo === 'muestreo' && resp.muestreo_info) {
                const mi = resp.muestreo_info;
                ctx.lblTotalPdf.innerText = `${nombreDelFinal} · Muestreo #${mi.control_id} (${mi.revisados}/${mi.muestra} · Err: ${mi.errores_detectados}/${mi.errores_permitidos})`;
            } else {
                ctx.lblTotalPdf.innerText = `${nombreDelFinal}`;
            }
            // Guardar prefetch_data para descargarlo DESPUÉS de que termine de cargar el PDF #1 actual
            // (evita descargar 2 PDFs pesados al mismo tiempo y saturar el enlace con Stellum)
            ctx.pendingPrefetchData = resp.prefetch_data || null;

            await restaurarConexionVpnGuardada(ctx);
            reiniciarCaptura(ctx);
            cargarPdfActual(ctx);
        } catch (err) {
            ocultarCargando();
            console.error(' Error en cargarLoteDesdeServidor:', err);
            if (String(err.message || '').includes('fuera_horario')) {
                let msg = 'Tu horario laboral ha finalizado o aún no inicia.';
                try {
                    const idxJson = err.message.indexOf('{');
                    if (idxJson !== -1) {
                        const parsed = JSON.parse(err.message.slice(idxJson));
                        if (parsed.mensaje) msg = parsed.mensaje;
                    }
                } catch (_) { }
                if (typeof window.bloquearPorHorario === 'function') {
                    window.bloquearPorHorario(msg);
                    return;
                }
            }
            ctx.lblTotalPdf.innerText = "Error al buscar PDF";
            ctx.lblEstado.innerHTML = `<span class="text-red-500">${err.message}</span>`;
        }
    }

    /**
     * Procesa la acción de Renombrar / Validar.
     * @param {object} ctx - Contexto de ejecución.
     */
    async function procesarRenombrar(ctx) {
        if (ctx.guardandoCaptura) return;
        if (typeof window !== 'undefined' && window.INCONSISTENCIA_IMAGEN_EN_CAPTURA) return;
        if (ctx.accionEnEspera === "Duplicar") return;
        if (ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return;
        const pdf = ctx.listaPdfs[ctx.indiceActual];
        const nombreOriginal = normalizarNombreBase(pdf.nombre);
        const capturado = normalizarNombreBase(ctx.txtNombre.value);

        if (!validarInput(ctx)) return;

        // Asegurar que historialCapturas tenga siempre el nombre original en índice 0
        if (!Array.isArray(ctx.historialCapturas) || ctx.historialCapturas.length === 0) {
            ctx.historialCapturas = [nombreOriginal];
        }

        // Metadatos reales del registro de Stellum (indice_archivos_pdfs) para guardar en auditoria_sellos o archivos_muestreos
        const metaPdf = {
            sesion_id: pdf.sesion_id || ctx.loteActualId || null,
            auditoria_id: pdf.auditoria_id || null,
            muestreo_item_id: pdf.muestreo_item_id || null,
            modo_operacion: (typeof window !== 'undefined' && window.MODO_OPERACION_CAPTURA) ? window.MODO_OPERACION_CAPTURA : 'captura',
            indice_pdf_id: pdf.indice_pdf_id || null,
            ruta_origen: pdf.ruta_origen || '',
            archivo_original: pdf.nombre || '',
            paginas: pdf.paginas || 1,
            hash: pdf.hash || null,
            hash_anterior: pdf.hash_anterior || pdf.hash || null,
            hash_nuevo: pdf.hash_nuevo || pdf.hash || null,
            mismo_hash: !!(ctx.listaPdfs && ctx.listaPdfs.length > 1),
            tipo_documento: pdf.tipo || 'sellos',
            delegacion_id: ctx.delSeleccionada ? ctx.delSeleccionada.id : null,
        };

        // Verificar si coincide exactamente con el nombre original o es equivalente válido por:
        // 1) Diferencia de ceros a la izquierda en Libro (bloque 3)
        // 2) Tomo original 'AUXILIAR' capturado como '00' (bloque 4)
        // 3) Fraccionamiento original 'FRACCIONAMIENTOS_Y_COLONIAS' asignado desde catálogo según Libro (bloque 6)
        let coincideConOriginal = (capturado.toLowerCase() === nombreOriginal.toLowerCase());
        const notasEquivalencia = [];
        if (!coincideConOriginal && nombreOriginal !== '') {
            const pOrig = extraerSegmentosNombreSellos(nombreOriginal);
            const pCap  = extraerSegmentosNombreSellos(capturado);
            if (pOrig && pCap && pOrig.length === 9 && pCap.length === 9) {
                let todosEquivalentes = true;
                for (let i = 0; i < 9; i++) {
                    const segO = (pOrig[i] || '').trim();
                    const segC = (pCap[i] || '').trim();
                    if (segO.toLowerCase() === segC.toLowerCase()) {
                        continue;
                    }
                    // Bloque 3 (Libro): ceros a la izquierda
                    if (i === 2 && /^\d+$/.test(segO) && /^\d+$/.test(segC) && parseInt(segO, 10) === parseInt(segC, 10)) {
                        notasEquivalencia.push(`Validado por diferencia de ceros (0) en el campo Libro (${segO} -> ${segC}).`);
                        continue;
                    }
                    // Bloque 4 (Tomo): AUXILIAR / AUXILIAR_* -> 00
                    if (i === 3 && (segO.toUpperCase() === 'AUXILIAR' || segO.toUpperCase().startsWith('AUXILIAR_')) && segC === '00') {
                        notasEquivalencia.push(`Validado por equivalencia en Tomo (${segO.toUpperCase()} -> 00).`);
                        continue;
                    }
                    // Bloque 6 (Fraccionamiento): FRACCIONAMIENTOS_Y_COLONIAS o Tomo = AUXILIAR -> catálogo por número de Libro
                    const esFraccAutoOrigen = segO.toUpperCase() === 'FRACCIONAMIENTOS_Y_COLONIAS'
                        || String(pOrig[3] || '').toUpperCase() === 'AUXILIAR';
                    if (i === 5 && esFraccAutoOrigen && /^\d+$/.test(pCap[2] || '')) {
                        const fraccEsperado = (typeof CapturaReglas !== 'undefined' && typeof CapturaReglas.detectarFraccionamientoPorLibro === 'function')
                            ? CapturaReglas.detectarFraccionamientoPorLibro(pCap[2], pCap[0], pCap[1])
                            : null;
                        if (fraccEsperado && segC.toUpperCase() === fraccEsperado.toUpperCase()) {
                            notasEquivalencia.push(`Validado por asignación automática de Fraccionamiento según Libro (${segO} -> ${segC}).`);
                            continue;
                        }
                    }
                    todosEquivalentes = false;
                    break;
                }
                if (todosEquivalentes) {
                    coincideConOriginal = true;
                }
            }
        }
        const notaEquivalencia = notasEquivalencia.length > 0 ? notasEquivalencia.join(' ') : null;

        // Caso A: Coincide con el nombre original (o equivale por reglas de validación automática)
        if (coincideConOriginal) {
            const rutaArchivoOriginal = pdf.ruta_origen || pdf.ruta;
            const detalleValidacion = notaEquivalencia
                ? notaEquivalencia
                : (ctx.accionEnEspera === "Renombrar"
                    ? 'Validado en segunda captura (coincide con nombre original)'
                    : 'Validado en primera captura');

            const btnRenVal = document.getElementById("btnRenombrar");
            if (btnRenVal) {
                btnRenVal.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-2"></i> Validando...';
                btnRenVal.disabled = true;
            }
            ctx.guardandoCaptura = true;
            mostrarCargando("Validando captura...");
            ctx.lblEstado.innerHTML =
                '<span class="text-green-600 dark:text-green-400 font-bold">Validando... ✅</span>';

            try {
                const respVal = await CapturaArchivos.validar(
                    ctx.dirSeleccionado.id,
                    rutaArchivoOriginal,
                    ctx.delSeleccionada ? ctx.delSeleccionada.id : null,
                    ctx.loteActualNombre,
                    { ...metaPdf, nuevo_nombre: capturado, detalles: detalleValidacion },
                );
                ocultarCargando();
                pdf.nombre_capturado = (respVal && respVal.archivo_nuevo) ? respVal.archivo_nuevo : capturado;
                if (respVal && respVal.auditoria_id) {
                    pdf.auditoria_id = respVal.auditoria_id;
                }
                reiniciarCaptura(ctx);

                if (respVal && respVal.fuera_horario_despues_de_guardar) {
                    await ctx.solicitarConfirmacion(
                        "Fin de horario laboral",
                        respVal.aviso_horario || "Tu turno ha finalizado. Este último registro se guardó correctamente, pero ya no podrás capturar más.",
                        "fa-clock",
                        "text-amber-500",
                        false,
                    );
                    if (typeof window.bloquearPorHorario === 'function') {
                        window.bloquearPorHorario(respVal.aviso_horario);
                    }
                    return;
                }

                if (respVal && (respVal.lote_completado || (Array.isArray(respVal.hermanos_eliminados_criterio) && respVal.hermanos_eliminados_criterio.length > 0))) {
                    (ctx.listaPdfs || []).forEach(item => { item.capturado = true; });
                }
                await avanzarSiguiente(ctx);
            } catch (err) {
                ocultarCargando();
                console.error("Error al validar: " + err.message);
                ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
            } finally {
                ctx.guardandoCaptura = false;
                ocultarCargando();
                if (btnRenVal) {
                    btnRenVal.innerHTML = '<i class="fa-solid fa-check mr-1"></i> Renombrar';
                }
            }
            return;
        }

        // Caso B: Primera captura distinta al nombre original -> solicitar segunda captura
        if (ctx.historialCapturas.length === 1) {
            ctx.historialCapturas.push(capturado);
            ctx.accionEnEspera = "Renombrar";

            const lblCaptura = document.getElementById("lblCaptura");
            if (lblCaptura) {
                lblCaptura.innerText = "Segunda captura";
                lblCaptura.className = "px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/50 text-amber-800 dark:text-amber-300 text-xs font-bold";
            }
            document.querySelectorAll('.sello-seg').forEach(el => { el.value = ''; });
            const previewEl = document.getElementById('lblPreviewNombreSellos');
            if (previewEl) previewEl.textContent = '—';
            ctx.txtNombre.value = "";
            if (typeof window.aplicarDelegacionDetectada === 'function') {
                window.aplicarDelegacionDetectada(ctx, !!ctx.delegacionDesbloqueada, true);
            }
            if (typeof window.ajustarTodosInputsDinamicos === 'function') {
                window.ajustarTodosInputsDinamicos();
            }
            ctx.txtNombre.dispatchEvent(new Event('input'));
            ctx.lblEstado.innerHTML = '<span class="text-amber-600 dark:text-amber-400 font-bold">Segunda captura: vuelva a capturar el nombre para confirmar.</span>';

            const selloDel = document.getElementById('selloDel');
            const selloSecc = document.getElementById('selloSecc');
            const selloLibro = document.getElementById('selloLibro');
            if (selloDel && selloDel.readOnly && selloSecc && selloSecc.readOnly && selloLibro) selloLibro.focus();
            else if (selloDel && selloDel.readOnly && selloSecc) selloSecc.focus();
            else if (selloDel) selloDel.focus();
            else ctx.txtNombre.focus();
            const btnDup = document.getElementById("btnDuplicar");
            if (btnDup) btnDup.disabled = true;
            return;
        }

        // Caso C: Segunda captura -> si coincide con primera captura, pasa directo con ese nombre;
        // si no coincide ni con la primera captura ni con el original (Caso A ya evaluado), mostrar alerta.
        if (
            ctx.historialCapturas.length >= 2 &&
            ctx.accionEnEspera === "Renombrar"
        ) {
            const primerCaptura = ctx.historialCapturas[1];
            if (capturado.toLowerCase() === primerCaptura.toLowerCase()) {
                const rutaOriginal = pdf.ruta_origen || pdf.ruta;
                const nuevoNombre = capturado;

                const btnRen = document.getElementById("btnRenombrar");
                if (btnRen) {
                    btnRen.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-2"></i> Guardando...';
                    btnRen.disabled = true;
                }
                ctx.guardandoCaptura = true;
                mostrarCargando("Guardando captura...");
                ctx.lblEstado.innerHTML =
                    '<span class="text-green-600 dark:text-green-400 font-bold"><i class="fa-solid fa-spinner fa-spin mr-1"></i> Guardando...</span>';

                const esAgregado = !!pdf.es_sello_agregado;
                const accionApi = esAgregado ? CapturaArchivos.agregarSello : CapturaArchivos.renombrar;
                const payloadExtra = {
                    ...metaPdf,
                    archivo_original: pdf.nombre_base_pdf || pdf.nombre || nuevoNombre,
                    quedan_pendientes_en_pdf: ctx.listaPdfs.some((p, i) => i !== ctx.indiceActual && !p.capturado),
                    detalles: esAgregado
                        ? 'Sello adicional agregado desde el mismo PDF en doble captura'
                        : 'Renombrado y validado en doble captura',
                };

                accionApi(
                    ctx.dirSeleccionado.id,
                    rutaOriginal,
                    nuevoNombre,
                    payloadExtra,
                )
                    .then(async (respRen) => {
                        if (respRen.ok) {
                            ocultarCargando();
                            pdf.nombre_capturado = (respRen && respRen.archivo_nuevo) ? respRen.archivo_nuevo : nuevoNombre;
                            if (respRen && respRen.auditoria_id) {
                                pdf.auditoria_id = respRen.auditoria_id;
                            }
                            reiniciarCaptura(ctx);
                            if (respRen.fuera_horario_despues_de_guardar) {
                                ocultarCargando();
                                await ctx.solicitarConfirmacion(
                                    "Fin de horario laboral",
                                    respRen.aviso_horario || "Tu turno ha finalizado. Este último registro se guardó correctamente, pero ya no podrás capturar más.",
                                    "fa-clock",
                                    "text-amber-500",
                                    false,
                                );
                                if (typeof window.bloquearPorHorario === 'function') {
                                    window.bloquearPorHorario(respRen.aviso_horario);
                                }
                                return;
                            }
                            if (respRen && (respRen.lote_completado || (Array.isArray(respRen.hermanos_eliminados_criterio) && respRen.hermanos_eliminados_criterio.length > 0))) {
                                (ctx.listaPdfs || []).forEach(item => { item.capturado = true; });
                            }
                            await avanzarSiguiente(ctx);
                        }
                    })
                    .catch((err) => {
                        console.error("Error en renombrar: " + err.message);
                        ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
                    })
                    .finally(() => {
                        ctx.guardandoCaptura = false;
                        ocultarCargando();
                        if (btnRen) {
                            btnRen.innerHTML = '<i class="fa-solid fa-check mr-1"></i> Renombrar';
                        }
                    });
                return;
            } else {
                await ctx.solicitarConfirmacion(
                    "No coinciden las capturas",
                    "Las capturas no coinciden entre sí ni con el nombre original. Verifique e intente de nuevo.",
                    "fa-triangle-exclamation",
                    "text-red-500",
                    false,
                );
                reiniciarCaptura(ctx);
                precargarNumeroRegistroSiGrupoHash(ctx);
            }
        }
    }

    /**
     * Procesa la acción de Duplicar.
     * @param {object} ctx - Contexto de ejecución.
     */
    async function procesarDuplicar(ctx) {
        if (ctx.accionEnEspera === "Renombrar") return;
        if (ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return;
        const pdf = ctx.listaPdfs[ctx.indiceActual];
        const capturado = ctx.txtNombre.value.trim().replace(/-/g, "_");

        if (!validarInput(ctx)) return;

        if (ctx.historialCapturas.length === 1) {
            ctx.historialCapturas.push(capturado);
            ctx.accionEnEspera = "Duplicar";

            const lblCaptura = document.getElementById("lblCaptura");
            if (lblCaptura) {
                lblCaptura.innerText = "Confirmación";
                lblCaptura.className = "text-lg font-bold text-amber-500";
            }
            ctx.lblEstado.innerText = "Confirme el nombre para duplicar.";
            ctx.txtNombre.value = "";
            ctx.txtNombre.focus();
            document.getElementById("btnRenombrar").disabled = true;
            return;
        }

        if (
            ctx.historialCapturas.length === 2 &&
            ctx.accionEnEspera === "Duplicar"
        ) {
            const primerCaptura = ctx.historialCapturas[1];
            if (capturado.toLowerCase() === primerCaptura.toLowerCase()) {
                const rutaOriginal = pdf.ruta;
                const nombreOriginal = pdf.nombre;
                const nuevoNombreDuplicado = capturado;

                const btnDup = document.getElementById("btnDuplicar");
                if (btnDup) {
                    btnDup.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-2"></i> Duplicando...';
                    btnDup.disabled = true;
                }
                mostrarCargando("Duplicando...");
                ctx.lblEstado.innerHTML =
                    '<span class="text-green-600 dark:text-green-400 font-bold"><i class="fa-solid fa-spinner fa-spin mr-1"></i> Duplicando...</span>';

                CapturaArchivos.duplicar(
                    ctx.dirSeleccionado.id,
                    rutaOriginal,
                    nuevoNombreDuplicado,
                    ctx.delSeleccionada.id,
                    ctx.loteActualNombre,
                )
                    .then((resp) => {
                        if (resp.ok) {
                            CapturaAuditoria.registrar({
                                id: resp.log_id || null, // avoid undefined ID
                                accion: "Duplicar",
                                disco: ctx.dirSeleccionado.id,
                                delegacion_id: ctx.delSeleccionada.id,
                                nombre_lote: ctx.loteActualNombre,
                                archivo_original: nombreOriginal + ".pdf",
                                archivo_nuevo: nuevoNombreDuplicado + ".pdf",
                                detalles: resp.duplicado_existente
                                    ? "Duplicado (ya existía en Calidad)"
                                    : "Copia enviada a Calidad",
                                paginas: resp.paginas || 0,
                            });
                        }
                    })
                    .then(() => {
                        // Limpieza de coincidencia redundante local de forma inmediata
                        const indexCoincidente = ctx.listaPdfs.findIndex(
                            (p) =>
                                p.nombre.replace(/-/g, "_").toLowerCase() ===
                                nuevoNombreDuplicado.toLowerCase() &&
                                p.ruta !== rutaOriginal,
                        );
                        if (indexCoincidente >= 0) {
                            ctx.listaPdfs.splice(indexCoincidente, 1);
                            if (indexCoincidente <= ctx.indiceActual) {
                                ctx.indiceActual = Math.max(0, ctx.indiceActual - 1);
                            }
                        }
                        reiniciarCaptura(ctx);
                        cargarPdfActual(ctx);
                    })
                    .catch((err) => {
                        console.error("Error al duplicar: " + err.message);
                        ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
                    })
                    .finally(() => {
                        ocultarCargando();
                        if (btnDup) {
                            btnDup.innerHTML = "Duplicar";
                        }
                    });
            } else {
                await ctx.solicitarConfirmacion(
                    "Error de Coincidencia",
                    "La confirmación no coincide con el nombre ingresado. Verifique e intente de nuevo.",
                    "fa-triangle-exclamation",
                    "text-red-500",
                    false,
                );
                reiniciarCaptura(ctx);
            }
        }
    }

    async function moverInconsistencia(ctx) {
        if (ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return;
        const pdf = ctx.listaPdfs[ctx.indiceActual];

        const autorizado = await ctx.solicitarPinMaestro();
        if (autorizado) {
            const rutaOriginal = pdf.ruta;
            const nombreOriginal = pdf.nombre;

            mostrarCargando("Moviendo a Inconsistencias...");
            ctx.lblEstado.innerHTML =
                '<span class="text-green-600 dark:text-green-400 font-bold"><i class="fa-solid fa-spinner fa-spin mr-1"></i> Moviendo a Inconsistencias...</span>';

            CapturaArchivos.moverInconsistencia(
                ctx.dirSeleccionado.id,
                rutaOriginal,
            )
                .then((resp) => {
                    if (resp.ok) {
                        CapturaAuditoria.registrar({
                            accion: "Inconsistencia",
                            disco: ctx.dirSeleccionado.id,
                            delegacion_id: ctx.delSeleccionada.id,
                            nombre_lote: ctx.loteActualNombre,
                            archivo_original: nombreOriginal + ".pdf",
                            archivo_nuevo: nombreOriginal + ".pdf",
                            detalles: "Archivo movido a Inconsistencias",
                            paginas: resp.paginas || 0,
                        });
                    }
                })
                .then(() => {
                    avanzarSiguiente(ctx);
                })
                .catch((err) => {
                    console.error(
                        "Error al mover a inconsistencias: " + err.message,
                    );
                    ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
                })
                .finally(() => {
                    ocultarCargando();
                });
        }
    }

    /**
     * Mueve el archivo actual a la carpeta de Sellos.
     * @param {object} ctx - Contexto de ejecución.
     */
    async function moverSellos(ctx) {
        if (ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return;
        const pdf = ctx.listaPdfs[ctx.indiceActual];

        const seguro = await ctx.solicitarConfirmacion(
            "Mover a Sellos",
            `¿Está seguro de que desea mover el archivo '${pdf.nombre}.pdf' a la carpeta de Sellos?`,
            "fa-folder-open",
            "text-amber-500",
        );
        if (!seguro) {
            return;
        }

        const rutaOriginal = pdf.ruta;
        const nombreOriginal = pdf.nombre;

        mostrarCargando("Moviendo a Sellos...");
        ctx.lblEstado.innerHTML =
            '<span class="text-green-600 dark:text-green-400 font-bold"><i class="fa-solid fa-spinner fa-spin mr-1"></i> Moviendo a Sellos...</span>';

        CapturaArchivos.moverSellos(ctx.dirSeleccionado.id, rutaOriginal)
            .then((resp) => {
                if (resp.ok) {
                    CapturaAuditoria.registrar({
                        accion: "MoverInconsistencia",
                        disco: ctx.dirSeleccionado.id,
                        delegacion_id: ctx.delSeleccionada.id,
                        nombre_lote: ctx.loteActualNombre,
                        archivo_original: nombreOriginal + ".pdf",
                        archivo_nuevo: nombreOriginal + ".pdf",
                        detalles: "Enviado a Sellos",
                        paginas: resp.paginas || 0,
                    });
                }
            })
            .then(() => {
                avanzarSiguiente(ctx);
            })
            .catch((err) => {
                console.error("Error al mover a sellos: " + err.message);
                ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
            })
            .finally(() => {
                ocultarCargando();
            });
    }

    /**
     * Rota físicamente la página indicada del PDF (y de todos los PDFs en sesión que compartan el mismo hash),
     * actualizando hash_anterior y hash_nuevo en memoria, visor y base de datos.
     * @param {object}      ctx            - Contexto de ejecución.
     * @param {number}      grados         - Grados de rotación (-90, 90 o 180).
     * @param {number|null} paginaOpcional - Página seleccionada (1-indexed).
     */
    async function rotarPagina(ctx, grados, paginaOpcional = null) {
        if (!ctx.listaPdfs || ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return null;
        const pdf = ctx.listaPdfs[ctx.indiceActual];
        const pagina = Math.max(1, parseInt(paginaOpcional || ctx.nudPagina?.value || '1', 10) || 1);

        if (!ctx.dirSeleccionado) {
            ctx.lblEstado.innerHTML =
                '<span class="text-red-500 font-bold">Error: Sesión no iniciada</span>';
            return null;
        }

        try {
            ctx.lblEstado.innerHTML = `<span class="text-blue-500"><i class="fa-solid fa-spinner fa-spin mr-1"></i> Enviando indicación de rotación a Calidad...</span>`;

            const extraMeta = {
                solo_solicitud: true,
                total_paginas: pdf.paginas || 1,
                sesion_id: pdf.sesion_id || ctx.loteActualId || null,
                indice_pdf_id: pdf.indice_pdf_id || null,
                ruta_origen: pdf.ruta_origen || pdf.ruta || '',
                hash: pdf.hash || null,
                hash_anterior: pdf.hash_anterior || pdf.hash || null,
                delegacion_id: ctx.delSeleccionada ? ctx.delSeleccionada.id : null,
                lote: ctx.loteActualNombre || pdf.nombre || 'LOTE',
                archivos_grupo: ctx.listaPdfs.map(item => ({
                    sesion_id: item.sesion_id || null,
                    indice_pdf_id: item.indice_pdf_id || null,
                    nombre: item.nombre || '',
                    ruta: item.ruta || '',
                    ruta_origen: item.ruta_origen || '',
                    hash: item.hash || null,
                    es_sello_agregado: !!item.es_sello_agregado,
                })),
            };

            const resp = await CapturaArchivos.rotar(
                ctx.dirSeleccionado.id,
                pdf.ruta,
                pagina,
                grados,
                extraMeta,
            );

            if (resp && resp.ok) {
                const totalGrupo = resp.total_grupo || ctx.listaPdfs.length || 1;
                const sufGrupo = totalGrupo > 1 ? ` (${totalGrupo} PDFs con mismo hash)` : '';
                ctx.lblEstado.innerHTML = `<span class="text-emerald-600 dark:text-emerald-400 font-bold">Marcado para rotación por Calidad${sufGrupo} ✅ Puedes continuar capturando.</span>`;
                return resp;
            } else {
                throw new Error((resp && resp.mensaje) || 'No se pudo registrar la marca de rotación.');
            }
        } catch (err) {
            ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
            return null;
        }
    }

    /**
     * Libera el lote actual y cierra la sesión de captura.
     * @param {object} ctx - Contexto de ejecución.
     */
    async function cerrarSesion(ctx) {
        const seguro = await ctx.solicitarConfirmacion(
            "Cerrar Sesión",
            "¿Desea cerrar sesión y liberar el lote actual?",
            "fa-power-off",
            "text-red-500",
        );
        if (!seguro) return;

        if (ctx.timerPrefetch) {
            clearTimeout(ctx.timerPrefetch);
            ctx.timerPrefetch = null;
        }

        if (ctx.loteActualId) {
            try {
                await CapturaArchivos.liberarLote(ctx.loteActualId);
            } catch (err) {
                console.error("Error al liberar lote:", err);
            }
        }

        ctx.loteActualId = null;
        ctx.loteActualNombre = "";
        ctx.loteRutaRelativa = "";
        ctx.listaPdfs = [];
        ctx.indiceActual = 0;

        reiniciarCaptura(ctx);

        document.getElementById("pdfViewer").src = "about:blank";
        ctx.lblTotalPdf.innerText = "Seleccione Sesión";

        // Enviar petición POST de logout vía AJAX y luego redireccionar al login
        try {
            const token =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute("content") || "";
            await fetch("/logout", {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": token,
                    Accept: "application/json",
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({}),
            });
        } catch (err) {
            console.error("Error al cerrar sesión:", err);
        }

        window.location.href = "/login";
    }

    /**
     * Marca el archivo actual para Mover a Libros (solo en BD, previa confirmación, sin movimiento físico).
     * @param {object} ctx - Contexto de ejecución.
     */
    async function moverLibros(ctx) {
        if (!ctx.listaPdfs || ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return;
        const pdf = ctx.listaPdfs[ctx.indiceActual];

        // Reunir todos los PDFs reales del grupo con el mismo hash (excluyendo sellos agregados sintéticos)
        const pdfsGrupo = ctx.listaPdfs.filter(p => !p.es_sello_agregado);
        const listaAEnviar = pdfsGrupo.length > 0 ? pdfsGrupo : [pdf];
        const esGrupo = listaAEnviar.length > 1;

        const mensajeConfirm = esGrupo
            ? `¿Desea marcar los ${listaAEnviar.length} archivos con el mismo hash (incluyendo '${pdf.nombre}') para mover a Libros?`
            : `¿Desea marcar el archivo '${pdf.nombre}' para mover a Libros?`;

        const confirmar = await ctx.solicitarConfirmacion(
            "Mover a Libros",
            mensajeConfirm,
            "fa-book",
            "text-indigo-500",
        );
        if (!confirmar) return;

        const rutaArchivoOriginal = pdf.ruta_origen || pdf.ruta;

        const metaPdf = {
            sesion_id: pdf.sesion_id || ctx.loteActualId || null,
            indice_pdf_id: pdf.indice_pdf_id || null,
            ruta_origen: pdf.ruta_origen || '',
            archivo_original: pdf.nombre || '',
            paginas: pdf.paginas || 1,
            hash: pdf.hash || null,
            hash_anterior: pdf.hash_anterior || pdf.hash || null,
            hash_nuevo: pdf.hash_nuevo || pdf.hash || null,
            mismo_hash: esGrupo,
            tipo_documento: pdf.tipo || 'sellos',
            delegacion_id: ctx.delSeleccionada ? ctx.delSeleccionada.id : null,
            detalles: 'Marcado para mover a Libros (solo registro en BD)',
            archivos_grupo: listaAEnviar.map(item => ({
                sesion_id: item.sesion_id || null,
                indice_pdf_id: item.indice_pdf_id || null,
                ruta_origen: item.ruta_origen || item.ruta || '',
                archivo_original: item.nombre || '',
                paginas: item.paginas || 1,
                hash: item.hash || pdf.hash || null,
                hash_anterior: item.hash_anterior || item.hash || pdf.hash || null,
                hash_nuevo: item.hash_nuevo || item.hash || pdf.hash || null,
                tipo_documento: item.tipo || 'sellos',
                delegacion_id: ctx.delSeleccionada ? ctx.delSeleccionada.id : null,
            })),
        };

        mostrarCargando(esGrupo ? `Marcando ${listaAEnviar.length} archivos para Libros...` : "Marcando para Libros...");
        ctx.lblEstado.innerHTML = `<span class="text-indigo-600 dark:text-indigo-400 font-bold"><i class="fa-solid fa-book mr-1"></i> ${esGrupo ? `Marcando ${listaAEnviar.length} archivos para Libros...` : 'Marcando para Libros...'}</span>`;

        try {
            const resp = await CapturaArchivos.moverLibros(
                ctx.dirSeleccionado ? ctx.dirSeleccionado.id : 'irec',
                rutaArchivoOriginal,
                metaPdf,
            );
            ocultarCargando();
            if (!resp || !resp.ok) {
                throw new Error((resp && resp.mensaje) || 'No se pudo marcar para Libros.');
            }
            reiniciarCaptura(ctx);

            if (resp.fuera_horario_despues_de_guardar) {
                await ctx.solicitarConfirmacion(
                    "Fin de horario laboral",
                    resp.aviso_horario || "Tu turno ha finalizado. Este último registro se guardó correctamente, pero ya no podrás capturar más.",
                    "fa-clock",
                    "text-amber-500",
                    false,
                );
                if (typeof window.bloquearPorHorario === 'function') {
                    window.bloquearPorHorario(resp.aviso_horario);
                }
                return;
            }

            // Marcar todos los archivos del mismo hash como ya procesados para avanzar directo al siguiente PDF físico
            ctx.listaPdfs.forEach(item => { item.capturado = true; });
            avanzarSiguiente(ctx);
        } catch (err) {
            ocultarCargando();
            console.error("Error en moverLibros:", err);
            ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
        }
    }

    /**
     * Solicita autorización en tiempo real al supervisor para posponer ("skipear") el PDF actual
     * y liberarlo al día siguiente en el mismo turno del usuario.
     */
    async function posponerPdf(ctx) {
        if (!ctx.listaPdfs || ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return;
        const pdf = ctx.listaPdfs[ctx.indiceActual];

        const autorizado = await ctx.solicitarPinMaestro(
            'Posponer PDF',
            'Posponer (skipear) PDF para revisarlo mañana en el mismo turno'
        );
        if (!autorizado) return;

        const sesionId = pdf.sesion_id || ctx.loteActualId || null;
        mostrarCargando("Posponiendo PDF para tu siguiente turno...");
        ctx.lblEstado.innerHTML = '<span class="text-amber-600 dark:text-amber-400 font-bold"><i class="fa-solid fa-clock-rotate-left mr-1"></i> Posponiendo PDF...</span>';

        try {
            const resp = await CapturaArchivos.posponerPdf(
                sesionId,
                'Pospuesto con autorización del supervisor para revisar en el siguiente turno'
            );
            ocultarCargando();
            if (!resp || !resp.ok) {
                throw new Error((resp && resp.mensaje) || 'No se pudo posponer el PDF.');
            }
            // Pasar al SIGUIENTE PDF físico completo (no al siguiente sello del mismo PDF)
            invalidarPrefetchPendiente(ctx, false);
            ctx.listaPdfs = [];
            ctx.indiceActual = 0;
            reiniciarCaptura(ctx);
            avanzarSiguiente(ctx);
        } catch (err) {
            ocultarCargando();
            console.error("Error al posponer PDF:", err);
            ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">Error: ${err.message}</span>`;
        }
    }

    // =========================================================================
    // CONEXIÓN DIRECTA AL SERVIDOR POR VPN (Servidor + showDirectoryPicker + webkitdirectory)
    // Stellum sigue asignando qué PDF mostrar; se conecta directo sin mostrar
    // modales con la dirección del servidor ni los nombres de los PDFs.
    // =========================================================================
    let vpnDirHandle = null;
    let vpnHandlePendientePermiso = null;
    let vpnArchivosMapa = null; // Fallback universal (<input webkitdirectory>) para navegadores sin showDirectoryPicker
    const vpnBlobsRotados = new Map(); // Conserva en memoria los PDFs rotados durante la sesión VPN
    let vpnServidorDirecto = false;
    let vpnForzarStellum = false;
    let vpnInputFallbackVinculado = false;
    let vpnCtxActivo = null;
    let vpnRestauracionIntentada = false;

    const VPN_IDB_NAME = 'captura_irec_vpn_db';
    const VPN_IDB_STORE = 'handles';
    const VPN_IDB_KEY = 'vpn_dir_handle';

    function abrirVpnIdb() {
        return new Promise((resolve, reject) => {
            if (typeof indexedDB === 'undefined') return resolve(null);
            const req = indexedDB.open(VPN_IDB_NAME, 1);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains(VPN_IDB_STORE)) {
                    db.createObjectStore(VPN_IDB_STORE);
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => resolve(null);
        });
    }

    async function guardarHandleVpnDb(handle) {
        try {
            const db = await abrirVpnIdb();
            if (!db) return;
            await new Promise((resolve) => {
                const tx = db.transaction(VPN_IDB_STORE, 'readwrite');
                tx.objectStore(VPN_IDB_STORE).put(handle, VPN_IDB_KEY);
                tx.oncomplete = () => resolve();
                tx.onerror = () => resolve();
            });
            db.close();
        } catch (_) {}
    }

    async function leerHandleVpnDb() {
        try {
            const db = await abrirVpnIdb();
            if (!db) return null;
            const handle = await new Promise((resolve) => {
                const tx = db.transaction(VPN_IDB_STORE, 'readonly');
                const req = tx.objectStore(VPN_IDB_STORE).get(VPN_IDB_KEY);
                req.onsuccess = () => resolve(req.result || null);
                req.onerror = () => resolve(null);
            });
            db.close();
            return handle;
        } catch (_) {
            return null;
        }
    }

    async function eliminarHandleVpnDb() {
        try {
            const db = await abrirVpnIdb();
            if (!db) return;
            await new Promise((resolve) => {
                const tx = db.transaction(VPN_IDB_STORE, 'readwrite');
                tx.objectStore(VPN_IDB_STORE).delete(VPN_IDB_KEY);
                tx.oncomplete = () => resolve();
                tx.onerror = () => resolve();
            });
            db.close();
        } catch (_) {}
    }

    async function restaurarConexionVpnGuardada(ctx) {
        if (vpnRestauracionIntentada || vpnDirHandle || vpnForzarStellum) return;
        vpnRestauracionIntentada = true;
        vpnCtxActivo = ctx;

        const savedHandle = await leerHandleVpnDb();
        if (!savedHandle || typeof savedHandle.queryPermission !== 'function') return;

        try {
            const perm = await savedHandle.queryPermission({ mode: 'read' });
            if (perm === 'granted') {
                vpnDirHandle = savedHandle;
                vpnHandlePendientePermiso = null;
                actualizarUiEstadoVpn();
                console.log('🔌 [Conexión PDF] Reconectado automáticamente tras recargar a: VPN Directo (Carpeta guardada)');
            } else if (perm === 'prompt') {
                vpnHandlePendientePermiso = savedHandle;
                actualizarUiEstadoVpn();
                console.log('🔌 [Conexión PDF] Carpeta VPN guardada lista para reconectar con 1 clic.');
            }
        } catch (_) {}
    }

    function actualizarUiEstadoVpn() {
        const btnTop = document.getElementById('btnConexionVpn');
        const lblTop = document.getElementById('lblBtnConexionVpn');
        const conectado = !!(vpnDirHandle || vpnArchivosMapa || vpnServidorDirecto);

        if (conectado) {
            if (btnTop) {
                btnTop.className = 'ml-1 px-2.5 py-0.5 bg-emerald-600 hover:bg-emerald-500 text-white border border-emerald-400 font-extrabold rounded text-[11px] shadow-sm flex items-center gap-1 transition';
            }
            if (lblTop) lblTop.textContent = 'VPN Directo ✓';
        } else if (vpnHandlePendientePermiso) {
            if (btnTop) {
                btnTop.className = 'ml-1 px-2.5 py-0.5 bg-amber-500 hover:bg-amber-400 text-slate-950 border border-amber-300 font-extrabold rounded text-[11px] shadow-sm flex items-center gap-1 transition';
            }
            if (lblTop) lblTop.textContent = 'Reconectar VPN';
        } else {
            if (btnTop) {
                btnTop.className = 'ml-1 px-2.5 py-0.5 bg-slate-800 hover:bg-slate-700 text-sky-300 border border-sky-500/40 font-bold rounded text-[11px] shadow-sm flex items-center gap-1 transition';
            }
            if (lblTop) lblTop.textContent = 'VPN Directo';
        }
    }

    async function obtenerSubdirectorioInsensible(dirHandle, nombreBuscado) {
        try {
            return await dirHandle.getDirectoryHandle(nombreBuscado);
        } catch (e) {
            const target = nombreBuscado.toLowerCase();
            for await (const [name, handle] of dirHandle.entries()) {
                if (handle.kind === 'directory' && name.toLowerCase() === target) {
                    return handle;
                }
            }
            return null;
        }
    }

    async function obtenerArchivoInsensible(dirHandle, nombreArchivo) {
        try {
            return await dirHandle.getFileHandle(nombreArchivo);
        } catch (e) {
            const target = nombreArchivo.toLowerCase();
            for await (const [name, handle] of dirHandle.entries()) {
                if (handle.kind === 'file' && name.toLowerCase() === target) {
                    return handle;
                }
            }
            return null;
        }
    }

    async function recorrerRutaEnHandle(rootHandle, segmentos) {
        if (!rootHandle || !Array.isArray(segmentos) || segmentos.length === 0) return null;
        let actual = rootHandle;
        for (let i = 0; i < segmentos.length - 1; i++) {
            actual = await obtenerSubdirectorioInsensible(actual, segmentos[i]);
            if (!actual) return null;
        }
        const archivoHandle = await obtenerArchivoInsensible(actual, segmentos[segmentos.length - 1]);
        if (!archivoHandle) return null;
        const file = await archivoHandle.getFile();
        return new Blob([file], { type: 'application/pdf' });
    }

    async function leerPdfDesdeCarpetaVpn(rutaOrigen) {
        if ((!vpnDirHandle && !vpnArchivosMapa) || !rutaOrigen) return null;
        try {
            const partes = String(rutaOrigen)
                .replace(/\//g, '\\')
                .split('\\')
                .map(s => s.trim())
                .filter(Boolean);

            if (partes.length < 2) return null;

            // Modo 1: File System Access API (showDirectoryPicker)
            if (vpnDirHandle) {
                const nombreRaiz = String(vpnDirHandle.name || '').trim().toLowerCase();
                const intentos = [];

                if (nombreRaiz !== '') {
                    const idxMatch = partes.findIndex(p => p.toLowerCase() === nombreRaiz);
                    if (idxMatch !== -1 && idxMatch < partes.length - 1) {
                        intentos.push(partes.slice(idxMatch + 1));
                    }
                }
                if (/^\d{1,3}(\.\d{1,3}){3}$/.test(partes[0]) && partes.length > 2) {
                    intentos.push(partes.slice(2));
                }
                if (partes.length > 3) {
                    intentos.push(partes.slice(3));
                }

                for (const segs of intentos) {
                    const blob = await recorrerRutaEnHandle(vpnDirHandle, segs);
                    if (blob && blob.size > 100) {
                        return blob;
                    }
                }
            }

            // Modo 2: Fallback universal (<input webkitdirectory>)
            if (vpnArchivosMapa && vpnArchivosMapa.size > 0) {
                const nomArchivo = partes[partes.length - 1].toLowerCase();
                const carpetaPadre = partes[partes.length - 2].toLowerCase();
                const claveExacta = `${carpetaPadre}/${nomArchivo}`;
                const fileMatch = vpnArchivosMapa.get(claveExacta) || vpnArchivosMapa.get(nomArchivo) || null;
                if (fileMatch) {
                    return new Blob([fileMatch], { type: 'application/pdf' });
                }
            }
        } catch (err) {
            console.warn('🔌 [Conexión PDF] No se pudo leer por VPN local, usando Stellum como respaldo.');
        }
        return null;
    }

    function vincularInputFallbackVpn() {
        if (vpnInputFallbackVinculado) return;
        vpnInputFallbackVinculado = true;
        const inputEl = document.getElementById('inputCarpetaVpnFallback');
        if (!inputEl) return;

        inputEl.addEventListener('change', () => {
            const files = inputEl.files;
            if (!files || files.length === 0) return;

            const mapa = new Map();
            for (let i = 0; i < files.length; i++) {
                const f = files[i];
                const rel = String(f.webkitRelativePath || f.name).replace(/\\/g, '/').toLowerCase();
                const segs = rel.split('/').filter(Boolean);
                const nom = segs[segs.length - 1];
                if (!nom || !nom.endsWith('.pdf')) continue;
                mapa.set(nom, f);
                if (segs.length >= 2) {
                    mapa.set(`${segs[segs.length - 2]}/${nom}`, f);
                }
            }

            vpnArchivosMapa = mapa;
            vpnDirHandle = null;
            actualizarUiEstadoVpn();
            console.log(`🔌 [Conexión PDF] Conectado a: VPN Directo (Carpeta seleccionada, ${files.length} archivos indexados)`);

            if (vpnCtxActivo) {
                if (vpnCtxActivo.lblEstado) {
                    vpnCtxActivo.lblEstado.innerHTML = '<span class="text-emerald-600 dark:text-emerald-400 font-bold">Conexión directa (VPN) activada ✓</span>';
                }
                if (vpnCtxActivo.listaPdfs && vpnCtxActivo.listaPdfs.length > 0) {
                    cargarPdfActual(vpnCtxActivo);
                }
            }
            inputEl.value = '';
        });
    }

    async function toggleConexionDirectaVpn(ctx, forzarConectar = false) {
        vpnCtxActivo = ctx;
        vincularInputFallbackVpn();

        // Si ya está conectado y el usuario hizo clic manual en el botón, desconectar y volver a Stellum
        if (!forzarConectar && (vpnDirHandle || vpnArchivosMapa || vpnServidorDirecto)) {
            vpnDirHandle = null;
            vpnHandlePendientePermiso = null;
            vpnArchivosMapa = null;
            vpnServidorDirecto = false;
            vpnForzarStellum = true;
            await eliminarHandleVpnDb();
            actualizarUiEstadoVpn();
            console.log('🔌 [Conexión PDF] Conectado a: Stellum (Conexión directa VPN desactivada)');
            if (ctx.lblEstado) {
                ctx.lblEstado.innerHTML = '<span class="text-sky-600 dark:text-sky-400 font-bold">Usando Stellum (estándar).</span>';
            }
            return;
        }

        // Cancelar de inmediato cualquier descarga lenta de Stellum que esté en curso para no tener que esperar
        vpnForzarStellum = false;
        if (ctx.abortPdfFetch) {
            try { ctx.abortPdfFetch.abort(); } catch (_) {}
            ctx.abortPdfFetch = null;
            ocultarCargando();
        }

        // 0. Si ya teníamos la carpeta guardada en IndexedDB (tras un F5), solo reactivar el permiso con 1 clic SIN abrir el selector
        if (vpnHandlePendientePermiso && typeof vpnHandlePendientePermiso.requestPermission === 'function') {
            try {
                const perm = await vpnHandlePendientePermiso.requestPermission({ mode: 'read' });
                if (perm === 'granted') {
                    vpnDirHandle = vpnHandlePendientePermiso;
                    vpnHandlePendientePermiso = null;
                    actualizarUiEstadoVpn();
                    console.log('🔌 [Conexión PDF] Reconectado a: VPN Directo (Carpeta guardada)');
                    if (ctx.lblEstado) {
                        ctx.lblEstado.innerHTML = '<span class="text-emerald-600 dark:text-emerald-400 font-bold">Conexión directa (VPN) reconectada ✓</span>';
                    }
                    if (ctx.listaPdfs && ctx.listaPdfs.length > 0) {
                        cargarPdfActual(ctx);
                    }
                    return;
                }
            } catch (_) {
                vpnHandlePendientePermiso = null;
            }
        }

        // 1. Verificar primero si el propio servidor ya tiene acceso directo a la ruta VPN (sin abrir nada al usuario)
        const pdfActual = (ctx.listaPdfs && ctx.indiceActual >= 0) ? ctx.listaPdfs[ctx.indiceActual] : null;
        if (pdfActual && ctx.dirSeleccionado && pdfActual.ruta) {
            try {
                const urlCheck = CapturaArchivos.urlVerPdf(ctx.dirSeleccionado.id, pdfActual.ruta) + '&verificar_vpn=1';
                const rChk = await fetch(urlCheck, { credentials: 'same-origin' });
                if (rChk.ok) {
                    const dataChk = await rChk.json();
                    if (dataChk && dataChk.vpn_directo) {
                        vpnServidorDirecto = true;
                        actualizarUiEstadoVpn();
                        console.log('🔌 [Conexión PDF] Conectado a: VPN Directo (Servidor)');
                        if (ctx.lblEstado) {
                            ctx.lblEstado.innerHTML = '<span class="text-emerald-600 dark:text-emerald-400 font-bold">Conexión directa al servidor (VPN) activa ✓</span>';
                        }
                        cargarPdfActual(ctx);
                        return;
                    }
                }
            } catch (eChk) {
                // Continuar con selector directo del navegador
            }
        }

        // 2. Si el navegador soporta File System Access API (Chrome/Edge HTTPS o localhost), abrir selector directo sin modal
        if (typeof window.showDirectoryPicker === 'function') {
            try {
                const handle = await window.showDirectoryPicker({ mode: 'read' });
                if (!handle) return;
                vpnDirHandle = handle;
                vpnHandlePendientePermiso = null;
                vpnArchivosMapa = null;
                await guardarHandleVpnDb(handle);
                actualizarUiEstadoVpn();
                console.log('🔌 [Conexión PDF] Conectado a: VPN Directo (Carpeta de red / PC)');
                if (ctx.lblEstado) {
                    ctx.lblEstado.innerHTML = '<span class="text-emerald-600 dark:text-emerald-400 font-bold">Conexión directa (VPN) activada ✓</span>';
                }
                if (ctx.listaPdfs && ctx.listaPdfs.length > 0) {
                    cargarPdfActual(ctx);
                }
                return;
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                // Si falla por contexto no seguro u otra restricción, caer al fallback universal
            }
        }

        // 3. Fallback universal compatible con TODOS los navegadores (HTTP, HTTPS, Firefox, Chrome, Edge)
        const inputEl = document.getElementById('inputCarpetaVpnFallback');
        if (inputEl) {
            inputEl.click();
        }
    }

    // API pública
    return {
        reiniciarCaptura,
        cargarPdfActual,
        avanzarSiguiente,
        validarInput,
        cargarLoteDesdeServidor,
        precargarSiguientePdfEnSegundoPlano,
        agregarSelloAlPdfActual,
        procesarRenombrar,
        procesarDuplicar,
        moverInconsistencia,
        moverSellos,
        moverLibros,
        posponerPdf,
        rotarPagina,
        toggleConexionDirectaVpn,
        cerrarSesion,
    };
})();
