@extends('layouts.crud')

@section('titulo', 'Registro de Huellas')
@section('crud_modulo', 'Asistencias')
@section('crud_titulo', 'Registro de Huellas Biométricas')
@section('crud_subtitulo', 'Enrola 3 muestras por dedo directamente desde el navegador con el lector ZKTeco ZK9500 (ZKBIOOnline local).')

@section('crud_acciones')
    <div class="d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
        <a href="{{ route('admin.asistencias.checador') }}" class="btn btn-primary btn-sm font-weight-bold" style="background:#034d6d;border-color:#034d6d;">
            <i class="fa-solid fa-id-badge mr-1"></i> Ir al Checador
        </a>
        <a href="{{ route('admin.asistencias.index') }}" class="btn btn-outline-secondary btn-sm font-weight-bold">
            <i class="fa-solid fa-file-excel mr-1"></i> Reportes
        </a>
    </div>
@endsection

@section('contenido')
<div class="row">
    <!-- Estado del lector -->
    <div class="col-12 mb-3">
        <div class="card border-0 shadow-sm" style="border-radius: 12px;">
            <div class="card-body py-2 px-4 d-flex flex-wrap align-items-center justify-content-between" style="gap: 0.75rem;">
                <div class="d-flex align-items-center" style="gap: 0.6rem;">
                    <span id="dotLectorEnrol" class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#94a3b8;"></span>
                    <span class="small font-weight-bold text-dark" id="lblEstadoLectorEnrol">Conectando a ZKBIOOnline...</span>
                    <span class="small text-muted" id="lblUrlLectorEnrol"></span>
                </div>
                <div class="d-flex align-items-center" style="gap: 0.5rem;">
                    <select id="selectUrlZkbioEnrol" class="form-control form-control-sm" style="width: auto; font-size: 12px;">
                        <option value="http://127.0.0.1:22001/ZKBIOOnline">http://127.0.0.1:22001/ZKBIOOnline</option>
                        <option value="https://127.0.0.1:24008/ZKBIOOnline">https://127.0.0.1:24008/ZKBIOOnline</option>
                    </select>
                    <button type="button" id="btnReconectarEnrol" class="btn btn-sm btn-outline-primary font-weight-bold">
                        <i class="fa-solid fa-plug mr-1"></i> Reconectar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Columna izquierda: Lista de usuarios -->
    <div class="col-lg-5 mb-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-header bg-white border-bottom py-3">
                <div class="input-group input-group-sm">
                    <div class="input-group-prepend">
                        <span class="input-group-text bg-white"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                    </div>
                    <input type="text" id="txtBuscarUsuario" class="form-control" placeholder="Buscar por nombre, usuario o turno...">
                </div>
            </div>
            <div class="list-group list-group-flush" id="listaUsuariosEnrol" style="max-height: 520px; overflow-y: auto;">
                <div class="p-4 text-center text-muted small">Cargando usuarios activos...</div>
            </div>
        </div>
    </div>

    <!-- Columna derecha: Panel de enrolamiento 3 toques -->
    <div class="col-lg-7 mb-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-body p-4">
                <div id="panelSinSeleccion" class="text-center py-5 text-muted">
                    <i class="fa-solid fa-user-check mb-3" style="font-size: 2.5rem; color: #cbd5e1;"></i>
                    <h5 class="font-weight-bold text-dark">Selecciona un colaborador</h5>
                    <p class="small mb-0">Elige una persona de la lista izquierda para enrolar o administrar sus huellas.</p>
                </div>

                <div id="panelEnrolamiento" class="d-none">
                    <div class="d-flex justify-content-between align-items-start flex-wrap border-bottom pb-3 mb-3" style="gap:0.5rem;">
                        <div>
                            <h5 class="font-weight-bold text-dark mb-0" id="enrolNombreUsuario">—</h5>
                            <div class="small text-muted" id="enrolMetaUsuario">—</div>
                        </div>
                        <span class="badge badge-info px-2 py-1" id="enrolBadgeDedos">0 dedos</span>
                    </div>

                    <div class="form-row align-items-end mb-3">
                        <div class="col-sm-6 mb-2">
                            <label for="selectDedo" class="small font-weight-bold text-dark mb-1">Dedo a registrar</label>
                            <select id="selectDedo" class="form-control form-control-sm">
                                @foreach($dedos as $clave => $etiqueta)
                                    <option value="{{ $clave }}" {{ $clave === $dedoDefault ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6 mb-2 d-flex" style="gap: 0.5rem;">
                            <button type="button" id="btnIniciarEnrol" class="btn btn-primary btn-sm font-weight-bold flex-fill" style="background:#034d6d;border-color:#034d6d;">
                                <i class="fa-solid fa-fingerprint mr-1"></i> Capturar 3 Toques
                            </button>
                            <button type="button" id="btnCancelarEnrol" class="btn btn-outline-danger btn-sm font-weight-bold d-none">
                                <i class="fa-solid fa-xmark"></i> Cancelar
                            </button>
                        </div>
                    </div>

                    <!-- Indicador visual de los 3 toques -->
                    <div class="rounded border bg-light p-3 mb-3 text-center">
                        <div class="d-flex justify-content-center align-items-center mb-2" style="gap: 1.5rem;">
                            @for($i = 1; $i <= 3; $i++)
                                <div>
                                    <div id="pasoCirculo{{ $i }}" class="rounded-circle d-flex align-items-center justify-content-center mx-auto font-weight-bold"
                                         style="width:54px;height:54px;background:#e2e8f0;color:#64748b;border:2px solid #cbd5e1;transition:all .2s;">
                                        {{ $i }}/3
                                    </div>
                                    <div id="pasoCalidad{{ $i }}" class="text-muted mt-1" style="font-size:11px;">Pendiente</div>
                                </div>
                            @endfor
                        </div>
                        <div id="lblEstadoEnrol" class="small font-weight-bold text-dark mt-2">
                            Listo para iniciar captura de 3 toques del mismo dedo.
                        </div>
                    </div>

                    <!-- Huellas activas del usuario -->
                    <div>
                        <h6 class="small font-weight-bold text-uppercase text-muted mb-2">
                            <i class="fa-solid fa-list-check mr-1"></i> Huellas activas de este usuario
                        </h6>
                        <div id="contenedorHuellasUsuario" class="small text-muted">
                            Sin huellas registradas.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('pos-script')
<script src="{{ asset('js/biometrico/zkbioonline.js') }}?v={{ filemtime(public_path('js/biometrico/zkbioonline.js')) }}"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const ROUTES = {
        usuarios: "{{ route('admin.asistencias.biometrico.usuarios') }}",
        huellas: "{{ route('admin.asistencias.biometrico.huellas') }}",
        storeHuella: "{{ route('admin.asistencias.biometrico.huellas.store') }}",
        destroyHuellaTemplate: "{{ route('admin.asistencias.biometrico.huellas.destroy', ['id' => '__ID__']) }}",
    };

    const driver = new window.ZKBioOnlineDriver();
    const selectUrl = document.getElementById('selectUrlZkbioEnrol');
    if (selectUrl && driver.configuredUrl && [...selectUrl.options].some(o => o.value === driver.configuredUrl)) {
        selectUrl.value = driver.configuredUrl;
    }

    let todosUsuarios = [];
    let usuarioSel = null;
    let abortCtrl = null;
    let enrolando = false;

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[s]));
    }

    function esperarConSignal(ms, signal) {
        return new Promise((resolve, reject) => {
            if (signal && signal.aborted) {
                return reject(new DOMException('Captura cancelada', 'AbortError'));
            }
            const t = setTimeout(() => {
                if (signal) signal.removeEventListener('abort', onAbort);
                resolve();
            }, ms);
            function onAbort() {
                clearTimeout(t);
                reject(new DOMException('Captura cancelada', 'AbortError'));
            }
            if (signal) signal.addEventListener('abort', onAbort, { once: true });
        });
    }

    async function fetchJsonServer(url, options = {}, { retries = 2, timeoutMs = 15000 } = {}) {
        let lastErr = null;
        for (let attempt = 0; attempt <= retries; attempt++) {
            const ctrl = new AbortController();
            let timedOut = false;
            const timer = setTimeout(() => {
                timedOut = true;
                ctrl.abort();
            }, timeoutMs);

            try {
                const headers = {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(options.headers || {}),
                };
                const resp = await fetch(url, {
                    ...options,
                    credentials: 'same-origin',
                    headers,
                    signal: ctrl.signal,
                });

                if (resp.status === 419 || resp.status === 401) {
                    throw new Error('Tu sesión expiró (HTTP ' + resp.status + '). Recarga la página e inicia sesión nuevamente.');
                }

                const raw = await resp.text();
                let data = {};
                if (raw) {
                    try {
                        data = JSON.parse(raw);
                    } catch (_) {
                        if (resp.status >= 500 && attempt < retries) {
                            await new Promise(r => setTimeout(r, 500 * (attempt + 1)));
                            continue;
                        }
                        throw new Error(`El servidor devolvió una respuesta no válida (HTTP ${resp.status}).`);
                    }
                }

                if ((resp.status === 502 || resp.status === 503 || resp.status === 504) && attempt < retries) {
                    await new Promise(r => setTimeout(r, 600 * (attempt + 1)));
                    continue;
                }

                return { resp, data };
            } catch (err) {
                lastErr = timedOut
                    ? new Error('Tiempo de espera agotado al comunicar con el servidor. Verifica tu conexión a internet.')
                    : err;
                const esRed = timedOut || (err && err.name === 'TypeError');
                if (esRed && attempt < retries) {
                    await new Promise(r => setTimeout(r, 600 * (attempt + 1)));
                    continue;
                }
                if (err && err.name === 'TypeError') {
                    throw new Error('Error de conexión con el servidor (Failed to fetch). Verifica tu red e intenta nuevamente.');
                }
                throw lastErr;
            } finally {
                clearTimeout(timer);
            }
        }
        throw lastErr || new Error('No se pudo completar la petición al servidor.');
    }

    async function conectarLector() {
        const dot = document.getElementById('dotLectorEnrol');
        const lbl = document.getElementById('lblEstadoLectorEnrol');
        const urlEl = document.getElementById('lblUrlLectorEnrol');
        dot.style.background = '#f59e0b';
        lbl.textContent = 'Conectando...';
        try {
            const info = await driver.connect();
            dot.style.background = '#10b981';
            lbl.textContent = `Conectado (${info.deviceModel})`;
            urlEl.textContent = info.url;
            return true;
        } catch (err) {
            dot.style.background = '#ef4444';
            lbl.textContent = 'Sin conexión con ZKBIOOnline local';
            urlEl.textContent = '';
            return false;
        }
    }

    async function cargarUsuarios() {
        const cont = document.getElementById('listaUsuariosEnrol');
        try {
            const { resp, data } = await fetchJsonServer(ROUTES.usuarios, { method: 'GET' }, { retries: 2, timeoutMs: 15000 });
            if (resp.ok && data.ok && Array.isArray(data.usuarios)) {
                todosUsuarios = data.usuarios;
                renderListaUsuarios();
                if (usuarioSel) {
                    const actualizado = todosUsuarios.find(u => u.id === usuarioSel.id);
                    if (actualizado) {
                        usuarioSel = actualizado;
                        actualizarCabeceraUsuario();
                    }
                }
            } else {
                throw new Error(data.error || data.message || `HTTP ${resp.status}`);
            }
        } catch (err) {
            if (todosUsuarios.length === 0 && cont) {
                cont.innerHTML = `
                    <div class="p-4 text-center text-danger small">
                        <div class="mb-2">Error al cargar usuarios: ${escapeHtml(err.message)}</div>
                        <button type="button" id="btnReintentarUsuarios" class="btn btn-xs btn-outline-primary font-weight-bold">
                            <i class="fa-solid fa-rotate-right mr-1"></i> Reintentar
                        </button>
                    </div>
                `;
                document.getElementById('btnReintentarUsuarios')?.addEventListener('click', () => cargarUsuarios());
            }
        }
    }

    function renderListaUsuarios() {
        const q = (document.getElementById('txtBuscarUsuario').value || '').trim().toLowerCase();
        const filtrados = todosUsuarios.filter(u =>
            !q ||
            (u.name || '').toLowerCase().includes(q) ||
            (u.user || '').toLowerCase().includes(q) ||
            (u.turno || '').toLowerCase().includes(q)
        );

        const cont = document.getElementById('listaUsuariosEnrol');
        if (filtrados.length === 0) {
            cont.innerHTML = '<div class="p-4 text-center text-muted small">Sin coincidencias.</div>';
            return;
        }

        cont.innerHTML = filtrados.map(u => {
            const activo = usuarioSel && usuarioSel.id === u.id;
            const dedos = Number(u.dedos_activos_count || 0);
            const badgeCls = dedos > 0 ? 'badge-success' : 'badge-light border text-muted';
            return `
                <button type="button" data-uid="${u.id}" class="list-group-item list-group-item-action py-2 px-3 d-flex justify-content-between align-items-center ${activo ? 'active' : ''}">
                    <div class="text-left" style="min-width:0;">
                        <div class="font-weight-bold small text-truncate">${escapeHtml(u.name)}</div>
                        <div style="font-size:11px;opacity:.85;">${escapeHtml(u.turno)} · ${escapeHtml(u.user || '')}</div>
                    </div>
                    <span class="badge ${activo ? 'badge-light text-dark' : badgeCls} ml-2">${dedos} ${dedos === 1 ? 'dedo' : 'dedos'}</span>
                </button>
            `;
        }).join('');

        cont.querySelectorAll('button[data-uid]').forEach(btn => {
            btn.addEventListener('click', () => {
                if (enrolando) return;
                const uid = Number(btn.getAttribute('data-uid'));
                usuarioSel = todosUsuarios.find(u => u.id === uid) || null;
                if (usuarioSel) {
                    renderListaUsuarios();
                    mostrarPanelUsuario();
                }
            });
        });
    }

    function actualizarCabeceraUsuario() {
        document.getElementById('enrolNombreUsuario').textContent = usuarioSel.name;
        document.getElementById('enrolMetaUsuario').textContent = `Usuario: ${usuarioSel.user || '—'} · Turno: ${usuarioSel.turno}`;
        const dedos = Number(usuarioSel.dedos_activos_count || 0);
        document.getElementById('enrolBadgeDedos').textContent = `${dedos} ${dedos === 1 ? 'dedo' : 'dedos'} registrados`;
    }

    function resetPasos() {
        for (let i = 1; i <= 3; i++) {
            const c = document.getElementById(`pasoCirculo${i}`);
            const q = document.getElementById(`pasoCalidad${i}`);
            c.style.background = '#e2e8f0';
            c.style.color = '#64748b';
            c.style.borderColor = '#cbd5e1';
            c.innerHTML = `${i}/3`;
            q.textContent = 'Pendiente';
        }
        document.getElementById('lblEstadoEnrol').textContent = 'Listo para iniciar captura de 3 toques del mismo dedo.';
    }

    async function mostrarPanelUsuario() {
        document.getElementById('panelSinSeleccion').classList.add('d-none');
        document.getElementById('panelEnrolamiento').classList.remove('d-none');
        actualizarCabeceraUsuario();
        resetPasos();
        await cargarHuellasUsuario(usuarioSel.id);
    }

    async function cargarHuellasUsuario(userId) {
        const cont = document.getElementById('contenedorHuellasUsuario');
        cont.innerHTML = '<span class="text-muted">Cargando huellas...</span>';
        try {
            const { resp, data } = await fetchJsonServer(`${ROUTES.huellas}?user_id=${userId}`, { method: 'GET' }, { retries: 2, timeoutMs: 15000 });
            if (!resp.ok || !data.ok) {
                throw new Error(data.error || data.message || `HTTP ${resp.status}`);
            }
            const lista = Array.isArray(data.huellas) ? data.huellas : [];
            if (lista.length === 0) {
                cont.innerHTML = '<div class="text-muted py-2">Este usuario aún no tiene huellas registradas.</div>';
                return;
            }

            // Agrupar por dedo (cada dedo tiene 3 muestras)
            const porDedo = {};
            lista.forEach(h => {
                const key = h.dedo || 'pulgar_derecho';
                if (!porDedo[key]) {
                    porDedo[key] = { idRep: h.id, dedo_nombre: h.dedo_nombre || key, muestras: 0, calidad: h.calidad || 0, fecha: h.created_at || '' };
                }
                porDedo[key].muestras++;
            });

            cont.innerHTML = Object.values(porDedo).map(d => `
                <div class="d-flex justify-content-between align-items-center border rounded px-3 py-2 mb-2 bg-white">
                    <div>
                        <div class="font-weight-bold text-dark"><i class="fa-solid fa-fingerprint text-success mr-1"></i> ${escapeHtml(d.dedo_nombre)}</div>
                        <div class="text-muted" style="font-size:11px;">${d.muestras} muestras · Calidad ${d.calidad}% · ${escapeHtml(d.fecha)}</div>
                    </div>
                    <button type="button" class="btn btn-xs btn-outline-danger btn-eliminar-dedo" data-hid="${d.idRep}" data-dedo="${escapeHtml(d.dedo_nombre)}">
                        <i class="fa-solid fa-trash mr-1"></i> Quitar
                    </button>
                </div>
            `).join('');

            cont.querySelectorAll('.btn-eliminar-dedo').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const hid = btn.getAttribute('data-hid');
                    const dedoNom = btn.getAttribute('data-dedo');
                    const conf = await Swal.fire({
                        title: `¿Eliminar huella (${dedoNom})?`,
                        text: `Se desactivarán las muestras de ${dedoNom} para ${usuarioSel.name}.`,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, eliminar',
                        cancelButtonText: 'Cancelar',
                    });
                    if (!conf.isConfirmed) return;

                    try {
                        const deleteUrl = ROUTES.destroyHuellaTemplate.replace('__ID__', encodeURIComponent(hid)) + '?todo_el_dedo=1';
                        const { resp: respDel, data: resDel } = await fetchJsonServer(deleteUrl, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-TOKEN': CSRF },
                        }, { retries: 1, timeoutMs: 15000 });
                        if (respDel.ok && resDel.ok) {
                            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: resDel.mensaje || 'Huella eliminada', showConfirmButton: false, timer: 2500 });
                            await Promise.all([cargarUsuarios(), cargarHuellasUsuario(usuarioSel.id)]);
                        } else {
                            Swal.fire('Error', resDel.error || resDel.message || 'No se pudo eliminar la huella.', 'error');
                        }
                    } catch (errDel) {
                        Swal.fire('Error', errDel.message || 'No se pudo eliminar la huella.', 'error');
                    }
                });
            });
        } catch (err) {
            cont.innerHTML = `<div class="text-danger">Error cargando huellas: ${escapeHtml(err.message)}</div>`;
        }
    }

    async function iniciarEnrolamiento() {
        if (!usuarioSel || enrolando) return;
        if (!driver.connected) {
            const ok = await conectarLector();
            if (!ok) {
                Swal.fire('Lector desconectado', 'No se detectó ZKBIOOnline en esta PC. Verifica que el servicio esté activo y el ZK9500 conectado.', 'error');
                return;
            }
        }

        enrolando = true;
        abortCtrl = new AbortController();
        document.getElementById('btnIniciarEnrol').disabled = true;
        document.getElementById('btnCancelarEnrol').classList.remove('d-none');
        resetPasos();

        const dedo = document.getElementById('selectDedo').value;
        const dedoNombre = document.getElementById('selectDedo').selectedOptions[0]?.textContent || dedo;
        const muestras = [];

        try {
            for (let i = 1; i <= 3; i++) {
                const c = document.getElementById(`pasoCirculo${i}`);
                const q = document.getElementById(`pasoCalidad${i}`);
                c.style.background = '#e0f2fe';
                c.style.color = '#034d6d';
                c.style.borderColor = '#0284c7';
                q.textContent = 'Coloca el dedo...';
                document.getElementById('lblEstadoEnrol').textContent = `Toque ${i} de 3: coloca el ${dedoNombre} sobre el lector ZK9500...`;

                const sample = await driver.captureSample({
                    timeoutMs: 20000,
                    signal: abortCtrl.signal,
                });
                muestras.push(sample);

                c.style.background = '#dcfce7';
                c.style.color = '#15803d';
                c.style.borderColor = '#22c55e';
                c.innerHTML = '<i class="fa-solid fa-check"></i>';
                q.textContent = `Calidad ${sample.quality}%`;

                if (i < 3) {
                    document.getElementById('lblEstadoEnrol').textContent = `¡Toque ${i}/3 listo! Levanta el dedo y vuelve a colocarlo...`;
                    await esperarConSignal(850, abortCtrl.signal);
                }
            }

            document.getElementById('lblEstadoEnrol').textContent = 'Verificando consistencia de las 3 lecturas...';
            const merged = await driver.mergeThreeSamples(muestras[0], muestras[1], muestras[2]);

            document.getElementById('lblEstadoEnrol').textContent = 'Guardando en servidor...';
            const { resp, data } = await fetchJsonServer(ROUTES.storeHuella, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify({
                    user_id: usuarioSel.id,
                    dedo,
                    template: merged.template_b64,
                    muestra_1: merged.muestra_1_b64,
                    muestra_2: merged.muestra_2_b64,
                    muestra_3: merged.muestra_3_b64,
                    formato: merged.formato,
                    calidad: merged.avg_quality,
                    dispositivo_modelo: merged.device_model,
                }),
            }, { retries: 2, timeoutMs: 20000 });

            if (!resp.ok || !data.ok) {
                throw new Error(data.error || data.message || 'No se pudieron guardar las huellas.');
            }

            document.getElementById('lblEstadoEnrol').textContent = data.mensaje || 'Huellas guardadas correctamente.';
            Swal.fire({
                icon: 'success',
                title: 'Huella registrada',
                text: `${data.mensaje} (Calidad promedio: ${merged.avg_quality}%, similitud: ${merged.scores.join('/')})`,
                timer: 3200,
                showConfirmButton: false,
            });
            await Promise.all([cargarUsuarios(), cargarHuellasUsuario(usuarioSel.id)]);
        } catch (err) {
            if (err && err.name === 'AbortError') {
                document.getElementById('lblEstadoEnrol').textContent = 'Captura cancelada.';
            } else {
                document.getElementById('lblEstadoEnrol').textContent = `Error: ${err.message}`;
                if (err && err.code === 'FETCH_ERROR') {
                    conectarLector();
                }
                Swal.fire('No se completó el registro', err.message, 'warning');
            }
        } finally {
            enrolando = false;
            abortCtrl = null;
            document.getElementById('btnIniciarEnrol').disabled = false;
            document.getElementById('btnCancelarEnrol').classList.add('d-none');
        }
    }

    document.getElementById('btnIniciarEnrol').addEventListener('click', () => iniciarEnrolamiento());
    document.getElementById('btnCancelarEnrol').addEventListener('click', () => {
        if (abortCtrl) abortCtrl.abort();
        driver.cancelCapture();
    });
    document.getElementById('btnReconectarEnrol').addEventListener('click', () => conectarLector());
    document.getElementById('txtBuscarUsuario').addEventListener('input', () => renderListaUsuarios());
    if (selectUrl) {
        selectUrl.addEventListener('change', () => {
            driver.setConfiguredUrl(selectUrl.value);
            conectarLector();
        });
    }

    window.addEventListener('pagehide', () => {
        if (abortCtrl) abortCtrl.abort();
        driver.cancelCapture();
    });

    Promise.all([conectarLector(), cargarUsuarios()]);
});
</script>
@endsection
