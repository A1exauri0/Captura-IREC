@extends('layouts.crud')

@section('titulo', 'Checador Biométrico')
@section('crud_modulo', 'Asistencias')
@section('crud_titulo', 'Checador Biométrico Web')
@section('crud_subtitulo', 'Registro de entradas y salidas conectado directamente al lector ZKTeco ZK9500 (ZKBIOOnline local).')

@section('crud_acciones')
    <div class="d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
        <a href="{{ route('admin.asistencias.enrolamiento') }}" class="btn btn-outline-primary btn-sm font-weight-bold">
            <i class="fa-solid fa-fingerprint mr-1"></i> Registro de Huellas
        </a>
        <a href="{{ route('admin.asistencias.index') }}" class="btn btn-outline-secondary btn-sm font-weight-bold">
            <i class="fa-solid fa-file-excel mr-1"></i> Reportes
        </a>
    </div>
@endsection

@section('contenido')
<style>
    .kiosk-pulse {
        animation: kioskPulse 1.8s ease-in-out infinite;
    }
    @keyframes kioskPulse {
        0%, 100% { box-shadow: 0 0 0 0 rgba(3, 77, 109, 0.35); }
        50% { box-shadow: 0 0 0 18px rgba(3, 77, 109, 0); }
    }
    .finger-ring {
        width: 128px;
        height: 128px;
        border-radius: 9999px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto;
        transition: all 0.25s ease;
    }
</style>

<div class="row">
    <!-- Barra superior de estado del lector y reloj -->
    <div class="col-12 mb-3">
        <div class="card border-0 shadow-sm" style="border-radius: 12px;">
            <div class="card-body py-3 px-4 d-flex flex-wrap align-items-center justify-content-between" style="gap: 1rem;">
                <div>
                    <div id="lblRelojHora" class="font-weight-bold" style="font-size: 2rem; line-height: 1.1; color: #034d6d; font-variant-numeric: tabular-nums;">--:--:--</div>
                    <div id="lblRelojFecha" class="text-muted small text-capitalize mt-1">Sincronizando reloj del servidor...</div>
                </div>

                <div class="d-flex flex-wrap align-items-center" style="gap: 0.75rem;">
                    <div class="px-3 py-2 rounded border bg-light d-flex align-items-center" style="gap: 0.5rem;">
                        <span id="dotLector" class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#94a3b8;"></span>
                        <div>
                            <div class="small font-weight-bold text-dark" id="lblEstadoLector">Conectando lector...</div>
                            <div class="text-muted" style="font-size: 11px;" id="lblModeloLector">ZKBIOOnline local</div>
                        </div>
                    </div>

                    <div class="px-3 py-2 rounded border bg-light">
                        <div class="small font-weight-bold text-dark">
                            <i class="fa-solid fa-database text-primary mr-1"></i>
                            <span id="lblTotalHuellas">{{ number_format($huellasActivas) }}</span> huellas
                        </div>
                        <div class="text-muted" style="font-size: 11px;" id="lblSyncHuellas">En memoria</div>
                    </div>

                    <button type="button" id="btnReconectarLector" class="btn btn-sm btn-outline-primary font-weight-bold">
                        <i class="fa-solid fa-plug mr-1"></i> Reconectar
                    </button>
                    <button type="button" id="btnSyncHuellas" class="btn btn-sm btn-outline-secondary font-weight-bold">
                        <i class="fa-solid fa-rotate mr-1"></i> Sincronizar
                    </button>
                </div>
            </div>

            <!-- Configuración rápida de URL local de ZKBIOOnline (colapsable) -->
            <div class="card-footer bg-white border-top py-2 px-4 d-flex flex-wrap align-items-center justify-content-between" style="gap:0.5rem;">
                <small class="text-muted">
                    <i class="fa-solid fa-circle-info mr-1"></i>
                    Esta PC solo requiere el servicio <strong>ZKBIOOnline Service</strong> activo con el lector ZK9500 conectado por USB.
                </small>
                <div class="d-flex align-items-center" style="gap: 0.4rem;">
                    <label for="selectUrlZkbio" class="mb-0 small text-muted">Servicio local:</label>
                    <select id="selectUrlZkbio" class="form-control form-control-sm" style="width: auto; font-size: 12px;">
                        <option value="http://127.0.0.1:22001/ZKBIOOnline">http://127.0.0.1:22001/ZKBIOOnline</option>
                        <option value="https://127.0.0.1:24008/ZKBIOOnline">https://127.0.0.1:24008/ZKBIOOnline</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Columna izquierda: Estación de escaneo -->
    <div class="col-lg-7 mb-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-body d-flex flex-column justify-content-between text-center p-4">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="badge badge-light border px-2 py-1 text-muted">
                            Umbral de coincidencia: <strong>{{ $matchThreshold }}</strong>
                        </span>
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="chkEscuchaContinua" checked>
                            <label class="custom-control-label small font-weight-bold text-dark" for="chkEscuchaContinua">
                                Escucha continua automática
                            </label>
                        </div>
                    </div>

                    <div id="circuloHuella" class="finger-ring my-3" style="background: #e0f2fe; color: #034d6d; border: 3px solid #bae6fd;">
                        <i id="iconoHuella" class="fa-solid fa-fingerprint" style="font-size: 4rem;"></i>
                    </div>

                    <h4 id="lblTituloAccion" class="font-weight-bold text-dark mt-3 mb-1">Listo para checar</h4>
                    <p id="lblSubtituloAccion" class="text-muted mb-3">Presiona "Iniciar Checador" y coloca el dedo sobre el lector ZK9500.</p>

                    <div class="d-flex justify-content-center flex-wrap mb-3" style="gap: 0.6rem;">
                        <button type="button" id="btnIniciarEscucha" class="btn btn-primary font-weight-bold px-4" style="background:#034d6d;border-color:#034d6d;">
                            <i class="fa-solid fa-play mr-1"></i> Iniciar Checador
                        </button>
                        <button type="button" id="btnDetenerEscucha" class="btn btn-outline-danger font-weight-bold px-4 d-none">
                            <i class="fa-solid fa-stop mr-1"></i> Detener
                        </button>
                    </div>
                </div>

                <!-- Tarjeta de resultado del último chequeo -->
                <div id="cardResultado" class="rounded p-3 text-left d-none" style="border: 1px solid #cbd5e1; background: #f8fafc;">
                    <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 0.5rem;">
                        <div>
                            <div class="small text-uppercase font-weight-bold" id="resAccionBadge">—</div>
                            <h5 class="font-weight-bold mb-0 text-dark" id="resUsuarioNombre">—</h5>
                            <div class="small text-muted" id="resTurnoDetalle">—</div>
                        </div>
                        <div class="text-right">
                            <div class="font-weight-bold" style="font-size: 1.25rem;" id="resHora">—</div>
                            <div class="small" id="resScore">—</div>
                        </div>
                    </div>
                    <div class="mt-2 pt-2 border-top small font-weight-bold" id="resMensaje">—</div>
                </div>

                <!-- Aviso de ayuda si falla conexión a ZKBIOOnline -->
                <div id="alertaConexionZkbio" class="alert alert-warning text-left small mt-3 mb-0 d-none">
                    <div class="font-weight-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> No se detectó ZKBIOOnline en esta PC</div>
                    <div id="txtErrorZkbio"></div>
                    <div class="mt-2 text-muted" style="font-size: 11px;">
                        Si usas <code>https://127.0.0.1:24008/ZKBIOOnline/info</code>, ábrelo una vez en otra pestaña y acepta el certificado local, o selecciona <code>http://127.0.0.1:22001/ZKBIOOnline</code>.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Columna derecha: Chequeos recientes + Faltan por registrar entrada -->
    <div class="col-lg-5 mb-3 d-flex flex-column" style="gap: 0.75rem;">
        <div class="card border-0 shadow-sm" style="border-radius: 12px;">
            <div class="card-header bg-white border-bottom d-flex flex-wrap justify-content-between align-items-center py-2 px-3" style="gap: 0.5rem;">
                <h6 class="mb-0 font-weight-bold text-dark">
                    <i class="fa-solid fa-clock-rotate-left text-primary mr-1"></i> Chequeos Recientes
                </h6>
                <div class="d-flex flex-wrap align-items-center" style="gap: 0.4rem;">
                    <input type="date" id="inputFiltroFechaHoy" class="form-control form-control-sm"
                           value="{{ $fechaHoy ?? now()->toDateString() }}"
                           style="width: auto; font-size: 12px;" title="Filtrar por día">
                    <select id="selectFiltroTurnoHoy" class="form-control form-control-sm" style="width: auto; max-width: 160px; font-size: 12px;">
                        <option value="">Todos los turnos</option>
                        @foreach($turnos ?? [] as $t)
                            <option value="{{ $t->id }}" {{ (isset($turnoDefaultId) && (int) $turnoDefaultId === (int) $t->id) ? 'selected' : '' }}>{{ $t->nombre }}</option>
                        @endforeach
                    </select>
                    <button type="button" id="btnRefrescarHoy" class="btn btn-xs btn-outline-secondary" title="Actualizar lista">
                        <i class="fa-solid fa-rotate"></i>
                    </button>
                </div>
            </div>
            <div class="card-body p-0" style="max-height: 270px; overflow-y: auto;">
                <table class="table table-sm table-hover mb-0" style="font-size: 0.82rem;">
                    <thead class="thead-light">
                        <tr>
                            <th class="pl-3">Colaborador</th>
                            <th>Entrada</th>
                            <th>Salida</th>
                            <th class="pr-3">Estatus</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyChequeosHoy">
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">Cargando registros...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Lista de personas con turno que faltan por registrar entrada -->
        <div class="card border-0 shadow-sm" style="border-radius: 12px;">
            <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-2 px-3">
                <h6 class="mb-0 font-weight-bold text-dark" style="font-size: 0.88rem;">
                    <i class="fa-solid fa-user-clock text-warning mr-1"></i> Faltan por registrar entrada
                </h6>
                <span id="badgeTotalFaltantes" class="badge badge-warning font-weight-bold">0</span>
            </div>
            <div class="card-body p-0" style="max-height: 210px; overflow-y: auto;">
                <ul id="listaFaltantesEntrada" class="list-group list-group-flush" style="font-size: 0.8rem;">
                    <li class="list-group-item text-center text-muted py-3">Cargando...</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Overlay modal de procesamiento y resultado (bloquea y descarta lecturas del lector hasta finalizar) -->
<div id="overlayKiosko" class="d-none" style="position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.72);backdrop-filter:blur(3px);align-items:center;justify-content:center;padding:1rem;">
    <div id="overlayKioskoCard" class="bg-white shadow-lg text-center p-4" style="border-radius:16px;max-width:460px;width:100%;border:3px solid #034d6d;">
        <div id="overlayKioskoIconoWrap" class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle" style="width:92px;height:92px;background:#e0f2fe;color:#034d6d;">
            <i id="overlayKioskoIcono" class="fa-solid fa-spinner fa-spin" style="font-size:2.75rem;"></i>
        </div>
        <div id="overlayKioskoBadge" class="small font-weight-bold text-uppercase mb-1" style="letter-spacing:0.06em;color:#034d6d;">PROCESANDO</div>
        <h4 id="overlayKioskoTitulo" class="font-weight-bold text-dark mb-1">Verificando huella...</h4>
        <p id="overlayKioskoSubtitulo" class="text-muted small mb-2">Por favor retira el dedo del lector y espera un momento.</p>
        <div id="overlayKioskoExtra" class="small font-weight-bold mt-2"></div>
    </div>
</div>
@endsection

@section('pos-script')
<script src="{{ asset('js/biometrico/zkbioonline.js') }}?v={{ filemtime(public_path('js/biometrico/zkbioonline.js')) }}"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const MATCH_THRESHOLD = {{ (int) $matchThreshold }};
    const ROUTES = {
        ping: "{{ route('admin.asistencias.biometrico.ping') }}",
        huellas: "{{ route('admin.asistencias.biometrico.huellas') }}",
        checar: "{{ route('admin.asistencias.biometrico.checar') }}",
        hoy: "{{ route('admin.asistencias.biometrico.hoy') }}",
    };

    const driver = new window.ZKBioOnlineDriver();
    const selectUrl = document.getElementById('selectUrlZkbio');
    if (selectUrl && driver.configuredUrl) {
        if ([...selectUrl.options].some(o => o.value === driver.configuredUrl)) {
            selectUrl.value = driver.configuredUrl;
        }
    }

    let serverOffsetMs = new Date(@json($horaServidorIso)).getTime() - Date.now();
    let gallery = [];
    let galleryVersionHash = '';
    let escuchando = false;
    let abortCtrl = null;

    // Reloj sincronizado con servidor
    function actualizarReloj() {
        const ahora = new Date(Date.now() + serverOffsetMs);
        document.getElementById('lblRelojHora').textContent = ahora.toLocaleTimeString('es-MX', { hour12: false });
        document.getElementById('lblRelojFecha').textContent = ahora.toLocaleDateString('es-MX', {
            weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
        });
    }
    actualizarReloj();
    setInterval(actualizarReloj, 1000);

    // Beep suave con Web Audio API
    function reproducirTono(tipo = 'ok') {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.type = tipo === 'ok' ? 'sine' : 'triangle';
            osc.frequency.value = tipo === 'ok' ? 880 : (tipo === 'warn' ? 520 : 240);
            gain.gain.setValueAtTime(0.08, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + (tipo === 'ok' ? 0.18 : 0.3));
            osc.start();
            osc.stop(ctx.currentTime + (tipo === 'ok' ? 0.2 : 0.32));
        } catch (_) {}
    }

    function setVisualEstado(estado, titulo, subtitulo) {
        const circulo = document.getElementById('circuloHuella');
        const icono = document.getElementById('iconoHuella');
        document.getElementById('lblTituloAccion').textContent = titulo;
        document.getElementById('lblSubtituloAccion').textContent = subtitulo;

        circulo.classList.remove('kiosk-pulse');
        if (estado === 'escuchando') {
            circulo.style.background = '#e0f2fe';
            circulo.style.color = '#034d6d';
            circulo.style.borderColor = '#38bdf8';
            circulo.classList.add('kiosk-pulse');
            icono.className = 'fa-solid fa-fingerprint';
        } else if (estado === 'ok') {
            circulo.style.background = '#dcfce7';
            circulo.style.color = '#15803d';
            circulo.style.borderColor = '#4ade80';
            icono.className = 'fa-solid fa-circle-check';
        } else if (estado === 'warn') {
            circulo.style.background = '#fef9c3';
            circulo.style.color = '#a16207';
            circulo.style.borderColor = '#facc15';
            icono.className = 'fa-solid fa-clock';
        } else if (estado === 'error') {
            circulo.style.background = '#fee2e2';
            circulo.style.color = '#b91c1c';
            circulo.style.borderColor = '#f87171';
            icono.className = 'fa-solid fa-circle-xmark';
        } else {
            circulo.style.background = '#f1f5f9';
            circulo.style.color = '#475569';
            circulo.style.borderColor = '#cbd5e1';
            icono.className = 'fa-solid fa-fingerprint';
        }
    }

    async function conectarLector() {
        const dot = document.getElementById('dotLector');
        const lbl = document.getElementById('lblEstadoLector');
        const mod = document.getElementById('lblModeloLector');
        const alerta = document.getElementById('alertaConexionZkbio');

        dot.style.background = '#f59e0b';
        lbl.textContent = 'Conectando...';

        try {
            const info = await driver.connect();
            dot.style.background = '#10b981';
            lbl.textContent = 'Lector conectado';
            mod.textContent = `${info.deviceModel} · ${info.url}`;
            alerta.classList.add('d-none');
            if (selectUrl && [...selectUrl.options].some(o => o.value === info.url)) {
                selectUrl.value = info.url;
            }
            return true;
        } catch (err) {
            dot.style.background = '#ef4444';
            lbl.textContent = 'Lector desconectado';
            mod.textContent = 'Sin conexión con ZKBIOOnline';
            document.getElementById('txtErrorZkbio').textContent = err.message;
            alerta.classList.remove('d-none');
            return false;
        }
    }

    async function sincronizarHuellas(forzar = false) {
        try {
            const url = new URL(ROUTES.huellas, window.location.origin);
            url.searchParams.set('formato', 'zkfp10');
            if (!forzar && galleryVersionHash) {
                url.searchParams.set('version_hash', galleryVersionHash);
            }
            const resp = await fetch(url.toString(), { credentials: 'same-origin' });
            const data = await resp.json();
            if (!data.ok) return;

            if (!data.sin_cambios && Array.isArray(data.huellas)) {
                gallery = data.huellas;
                galleryVersionHash = data.version_hash || '';
            }
            document.getElementById('lblTotalHuellas').textContent = Number(gallery.length).toLocaleString('es-MX');
            document.getElementById('lblSyncHuellas').textContent = `Actualizado ${new Date().toLocaleTimeString('es-MX', { hour12: false })}`;
        } catch (err) {
            console.error('Error sincronizando huellas:', err);
        }
    }

    async function cargarChequeosHoy() {
        try {
            const fecha = document.getElementById('inputFiltroFechaHoy')?.value || '';
            const turnoId = document.getElementById('selectFiltroTurnoHoy')?.value || '';
            const url = new URL(ROUTES.hoy, window.location.origin);
            url.searchParams.set('limit', '100');
            if (fecha) {
                url.searchParams.set('fecha', fecha);
            }
            if (turnoId) {
                url.searchParams.set('turno_id', turnoId);
            }
            const resp = await fetch(url.toString(), { credentials: 'same-origin' });
            const data = await resp.json();
            const tbody = document.getElementById('tbodyChequeosHoy');
            if (!data.ok || !Array.isArray(data.registros) || data.registros.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">Sin chequeos registrados para este filtro.</td></tr>';
            } else {
                tbody.innerHTML = data.registros.map(r => {
                    const esRetardo = r.estatus === 'retardo' || Number(r.minutos_retardo || 0) > 0;
                    const claseEntrada = esRetardo ? 'text-danger' : 'text-success';
                    const tituloEntrada = esRetardo ? `Retardo (+${Number(r.minutos_retardo || 0)} min)` : 'A tiempo';
                    const finalizo = !!r.hora_salida;
                    const badgeEstatus = finalizo
                        ? '<span class="badge badge-secondary">Finalizó</span>'
                        : '<span class="badge badge-info">En turno</span>';
                    const docsHtml = (finalizo && r.documentos_dia !== null && r.documentos_dia !== undefined)
                        ? `<div class="text-muted font-weight-bold" style="font-size:11px;">${Number(r.documentos_dia).toLocaleString('es-MX')} docs</div>`
                        : '';

                    return `
                        <tr>
                            <td class="pl-3">
                                <div class="font-weight-bold text-dark">${escapeHtml(r.user_name)}</div>
                                <div class="text-muted" style="font-size:11px;">${escapeHtml(r.turno_nombre)}</div>
                            </td>
                            <td class="font-weight-bold ${claseEntrada}" title="${escapeHtml(tituloEntrada)}">${escapeHtml(r.hora_entrada || '—')}</td>
                            <td class="font-weight-bold text-dark">${escapeHtml(r.hora_salida || '—')}</td>
                            <td class="pr-3">${badgeEstatus}${docsHtml}</td>
                        </tr>
                    `;
                }).join('');
            }

            // Renderizar lista de personas con turno que faltan por registrar entrada
            const ulFalt = document.getElementById('listaFaltantesEntrada');
            const bdgFalt = document.getElementById('badgeTotalFaltantes');
            const faltantes = (data.ok && Array.isArray(data.faltantes)) ? data.faltantes : [];
            if (bdgFalt) {
                bdgFalt.textContent = String(faltantes.length);
                bdgFalt.className = faltantes.length > 0
                    ? 'badge badge-warning font-weight-bold'
                    : 'badge badge-success font-weight-bold';
            }
            if (ulFalt) {
                if (faltantes.length === 0) {
                    ulFalt.innerHTML = '<li class="list-group-item text-center text-success py-3 font-weight-bold"><i class="fa-solid fa-check-double mr-1"></i> Todos registraron su entrada.</li>';
                } else {
                    ulFalt.innerHTML = faltantes.map(f => `
                        <li class="list-group-item py-1 px-3 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="font-weight-bold text-dark">${escapeHtml(f.name)}</div>
                                <div class="text-muted" style="font-size:11px;">${escapeHtml(f.turno_nombre)}</div>
                            </div>
                            ${f.tiene_huella
                                ? '<span class="badge badge-light border text-muted" title="Con huella registrada"><i class="fa-solid fa-fingerprint text-primary"></i></span>'
                                : '<span class="badge badge-light border text-danger" title="Sin huella registrada">Sin huella</span>'}
                        </li>
                    `).join('');
                }
            }
        } catch (_) {}
    }

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[s]));
    }

    function mostrarTarjetaResultado(tipo, payload) {
        const card = document.getElementById('cardResultado');
        card.classList.remove('d-none');
        if (tipo === 'ok') {
            card.style.background = '#f0fdf4';
            card.style.borderColor = '#86efac';
        } else if (tipo === 'warn') {
            card.style.background = '#fefce8';
            card.style.borderColor = '#fde047';
        } else {
            card.style.background = '#fef2f2';
            card.style.borderColor = '#fca5a5';
        }

        document.getElementById('resAccionBadge').textContent = payload.accion || 'RESULTADO';
        document.getElementById('resUsuarioNombre').textContent = payload.usuario || '—';
        document.getElementById('resTurnoDetalle').textContent = payload.turno || '';
        document.getElementById('resHora').textContent = payload.hora || '';
        document.getElementById('resScore').textContent = payload.score ? `Similitud: ${payload.score}` : '';
        document.getElementById('resMensaje').textContent = payload.mensaje || '';
    }

    function mostrarOverlayKiosko(modo, badge, titulo, subtitulo, extra = '') {
        const ov = document.getElementById('overlayKiosko');
        const card = document.getElementById('overlayKioskoCard');
        const wrap = document.getElementById('overlayKioskoIconoWrap');
        const ico = document.getElementById('overlayKioskoIcono');
        const bdg = document.getElementById('overlayKioskoBadge');

        ov.classList.remove('d-none');
        ov.style.display = 'flex';
        bdg.textContent = badge || '';
        document.getElementById('overlayKioskoTitulo').textContent = titulo || '';
        document.getElementById('overlayKioskoSubtitulo').textContent = subtitulo || '';
        document.getElementById('overlayKioskoExtra').textContent = extra || '';

        if (modo === 'procesando') {
            card.style.borderColor = '#034d6d';
            wrap.style.background = '#e0f2fe';
            wrap.style.color = '#034d6d';
            bdg.style.color = '#034d6d';
            ico.className = 'fa-solid fa-spinner fa-spin';
        } else if (modo === 'ok') {
            card.style.borderColor = '#16a34a';
            wrap.style.background = '#dcfce7';
            wrap.style.color = '#15803d';
            bdg.style.color = '#15803d';
            ico.className = 'fa-solid fa-circle-check';
        } else if (modo === 'warn') {
            card.style.borderColor = '#d97706';
            wrap.style.background = '#fef9c3';
            wrap.style.color = '#a16207';
            bdg.style.color = '#a16207';
            ico.className = 'fa-solid fa-clock';
        } else {
            card.style.borderColor = '#dc2626';
            wrap.style.background = '#fee2e2';
            wrap.style.color = '#b91c1c';
            bdg.style.color = '#b91c1c';
            ico.className = 'fa-solid fa-circle-xmark';
        }
    }

    function ocultarOverlayKiosko() {
        const ov = document.getElementById('overlayKiosko');
        if (ov) {
            ov.classList.add('d-none');
            ov.style.display = 'none';
        }
    }

    async function ejecutarCicloEscucha() {
        const btnIni = document.getElementById('btnIniciarEscucha');
        const btnDet = document.getElementById('btnDetenerEscucha');
        btnIni.classList.add('d-none');
        btnDet.classList.remove('d-none');
        escuchando = true;

        if (!driver.connected) {
            const ok = await conectarLector();
            if (!ok) {
                detenerEscucha();
                return;
            }
        }

        if (gallery.length === 0) {
            await sincronizarHuellas(true);
        }

        while (escuchando) {
            abortCtrl = new AbortController();
            ocultarOverlayKiosko();
            setVisualEstado('escuchando', 'Coloca tu dedo en el lector', 'Esperando lectura del sensor ZK9500...');

            try {
                const sample = await driver.captureSample({
                    timeoutMs: 20000,
                    signal: abortCtrl.signal,
                    onQuality: (q) => {
                        document.getElementById('lblSubtituloAccion').textContent = `Huella detectada (calidad ${q}%) · procesando...`;
                    },
                });

                // Bloquear inmediatamente el lector para ignorar cualquier toque adicional mientras se procesa
                await driver.cancelCapture();
                mostrarOverlayKiosko(
                    'procesando',
                    'PROCESANDO HUELLA',
                    'Identificando colaborador...',
                    'Retira el dedo del lector. Se ignorarán nuevas lecturas hasta terminar.',
                    `Comparando contra ${gallery.length} huellas...`
                );
                setVisualEstado('escuchando', 'Procesando huella...', `Comparando contra ${gallery.length} huellas registradas...`);

                const match = await driver.identify1ToN(sample, gallery, MATCH_THRESHOLD, (actual, total) => {
                    document.getElementById('overlayKioskoExtra').textContent = `Verificando ${actual} / ${total} huellas...`;
                });

                if (!match.matched) {
                    reproducirTono('error');
                    const horaTxt = new Date(Date.now() + serverOffsetMs).toLocaleTimeString('es-MX', { hour12: false });
                    setVisualEstado('error', 'Huella no reconocida', `Mejor similitud: ${match.score} (mínimo ${MATCH_THRESHOLD}). Intenta de nuevo.`);
                    mostrarTarjetaResultado('error', {
                        accion: 'NO RECONOCIDA',
                        usuario: 'Huella no encontrada',
                        turno: '',
                        hora: horaTxt,
                        score: match.score,
                        mensaje: 'Coloca el dedo firmemente o solicita registro de huella con el administrador.',
                    });
                    mostrarOverlayKiosko(
                        'error',
                        'RECHAZADO · NO RECONOCIDA',
                        'Huella no reconocida',
                        'Coloca el dedo firmemente e intenta de nuevo.',
                        `Similitud máxima: ${match.score} (mínimo ${MATCH_THRESHOLD})`
                    );
                } else {
                    document.getElementById('overlayKioskoTitulo').textContent = match.user_name;
                    document.getElementById('overlayKioskoExtra').textContent = 'Registrando asistencia en servidor...';

                    // Registrar chequeo en AWS (con timeout, parseo seguro y 1 reintento ante micro-corte de red)
                    const enviarChequeo = async (confirmarSalidaTemprana = false) => {
                        let lastErr = null;
                        for (let attempt = 0; attempt < 2; attempt++) {
                            const ctrl = new AbortController();
                            let timedOut = false;
                            const timer = setTimeout(() => {
                                timedOut = true;
                                ctrl.abort();
                            }, 15000);
                            try {
                                const resp = await fetch(ROUTES.checar, {
                                    method: 'POST',
                                    credentials: 'same-origin',
                                    signal: ctrl.signal,
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-TOKEN': CSRF,
                                    },
                                    body: JSON.stringify({
                                        user_id: match.user_id,
                                        huella_id: match.huella_id,
                                        score: match.score,
                                        dispositivo: driver.deviceModel,
                                        confirmar_salida_temprana: confirmarSalidaTemprana,
                                    }),
                                });
                                if (resp.status === 419 || resp.status === 401) {
                                    throw new Error('Tu sesión expiró (HTTP ' + resp.status + '). Recarga la página para continuar.');
                                }
                                const raw = await resp.text();
                                let resData = {};
                                if (raw) {
                                    try {
                                        resData = JSON.parse(raw);
                                    } catch (_) {
                                        if (resp.status >= 500 && attempt === 0) {
                                            await new Promise(r => setTimeout(r, 600));
                                            continue;
                                        }
                                        throw new Error(`Respuesta inválida del servidor (HTTP ${resp.status}).`);
                                    }
                                }
                                if ((resp.status === 502 || resp.status === 503 || resp.status === 504) && attempt === 0) {
                                    await new Promise(r => setTimeout(r, 600));
                                    continue;
                                }
                                return { resp, resData };
                            } catch (err) {
                                lastErr = timedOut
                                    ? new Error('Tiempo de espera agotado al registrar asistencia en el servidor.')
                                    : err;
                                if ((timedOut || (err && err.name === 'TypeError')) && attempt === 0) {
                                    await new Promise(r => setTimeout(r, 600));
                                    continue;
                                }
                                if (err && err.name === 'TypeError') {
                                    throw new Error('Error de red al registrar asistencia (Failed to fetch). Intenta de nuevo.');
                                }
                                throw lastErr;
                            } finally {
                                clearTimeout(timer);
                            }
                        }
                        throw lastErr || new Error('No se pudo registrar la asistencia.');
                    };

                    let { resp, resData } = await enviarChequeo(false);

                    if (resp.ok && resData.ok && (resData.accion === 'confirmar_salida_temprana' || resData.requiere_confirmacion)) {
                        reproducirTono('warn');
                        ocultarOverlayKiosko();
                        const nombreConf = resData.usuario?.name || match.user_name;
                        const conf = await Swal.fire({
                            icon: 'warning',
                            title: '¿Registrar salida antes de tiempo?',
                            html: `<strong>${escapeHtml(nombreConf)}</strong><br>${escapeHtml(resData.mensaje || 'Aún no es tu hora de salida.')}`,
                            showCancelButton: true,
                            confirmButtonText: 'Sí, registrar salida',
                            cancelButtonText: 'No, cancelar',
                            confirmButtonColor: '#d97706',
                            allowOutsideClick: false,
                        });

                        if (conf.isConfirmed) {
                            mostrarOverlayKiosko(
                                'procesando',
                                'REGISTRANDO SALIDA',
                                nombreConf,
                                'Guardando salida anticipada en el servidor...',
                                ''
                            );
                            ({ resp, resData } = await enviarChequeo(true));
                        } else {
                            setVisualEstado('idle', 'Salida cancelada', `${nombreConf} continúa en turno.`);
                            mostrarOverlayKiosko('warn', 'CANCELADO', nombreConf, 'La salida anticipada fue cancelada. Continúas en turno.', '');
                            await new Promise(r => setTimeout(r, 1800));
                            await driver.cancelCapture();
                            ocultarOverlayKiosko();
                            if (!document.getElementById('chkEscuchaContinua').checked) break;
                            continue;
                        }
                    }

                    if (resp.ok && resData.ok) {
                        const esRetardo = resData.estatus === 'retardo' || (resData.minutos_retardo || 0) > 0;
                        const tipoVisual = esRetardo ? 'warn' : 'ok';
                        const accionTxt = String(resData.accion || 'chequeo').toUpperCase();
                        const horaSrv = (resData.hora_servidor || '').slice(11, 19);
                        const nombreUsr = resData.usuario?.name || match.user_name;
                        const extraDocs = (resData.documentos_dia !== null && resData.documentos_dia !== undefined)
                            ? ` · ${resData.documentos_dia} documento(s) hoy`
                            : '';

                        reproducirTono(tipoVisual);
                        setVisualEstado(tipoVisual, nombreUsr, resData.mensaje || 'Asistencia registrada');
                        mostrarTarjetaResultado(tipoVisual, {
                            accion: accionTxt,
                            usuario: nombreUsr,
                            turno: `Turno: ${resData.usuario?.turno || '—'} · Dedo: ${match.dedo_nombre || '—'}`,
                            hora: horaSrv,
                            score: match.score,
                            mensaje: resData.mensaje,
                        });
                        mostrarOverlayKiosko(
                            tipoVisual,
                            `RECONOCIDO · ${accionTxt}`,
                            nombreUsr,
                            resData.mensaje || 'Asistencia registrada correctamente.',
                            `Hora: ${horaSrv}${extraDocs}`
                        );
                        cargarChequeosHoy();
                    } else {
                        reproducirTono('warn');
                        const msgErr = resData.error || resData.mensaje || 'Registro rechazado por regla de asistencia.';
                        setVisualEstado('warn', match.user_name, msgErr);
                        mostrarTarjetaResultado('warn', {
                            accion: 'AVISO',
                            usuario: match.user_name,
                            turno: '',
                            hora: new Date(Date.now() + serverOffsetMs).toLocaleTimeString('es-MX', { hour12: false }),
                            score: match.score,
                            mensaje: msgErr,
                        });
                        mostrarOverlayKiosko(
                            'warn',
                            'AVISO DE ASISTENCIA',
                            match.user_name,
                            msgErr,
                            ''
                        );
                    }
                }

                // Mantener visible el mensaje de reconocimiento/rechazo e ignorar el lector durante la pausa
                await new Promise(r => setTimeout(r, 2800));
                // Limpiar cualquier búfer residual del lector antes de volver a escuchar
                await driver.cancelCapture();
                ocultarOverlayKiosko();

                if (!document.getElementById('chkEscuchaContinua').checked) {
                    break;
                }
            } catch (err) {
                ocultarOverlayKiosko();
                if (err && err.name === 'AbortError') {
                    break;
                }
                if (err && err.code === 'TIMEOUT') {
                    // Timeout normal sin dedo: si es escucha continua, reiniciar ciclo silenciosamente
                    if (document.getElementById('chkEscuchaContinua').checked && escuchando) {
                        continue;
                    }
                    setVisualEstado('idle', 'Tiempo de espera agotado', err.message);
                    break;
                }
                reproducirTono('error');
                setVisualEstado('error', 'Error de comunicación', err.message || 'Fallo al leer o registrar huella.');
                const reconectado = await conectarLector();
                if (reconectado && document.getElementById('chkEscuchaContinua').checked && escuchando) {
                    await new Promise(r => setTimeout(r, 2000));
                    continue;
                }
                break;
            }
        }

        detenerEscucha(false);
    }

    function detenerEscucha(resetVisual = true) {
        escuchando = false;
        if (abortCtrl) {
            abortCtrl.abort();
            abortCtrl = null;
        }
        ocultarOverlayKiosko();
        driver.cancelCapture();
        document.getElementById('btnIniciarEscucha').classList.remove('d-none');
        document.getElementById('btnDetenerEscucha').classList.add('d-none');
        if (resetVisual) {
            setVisualEstado('idle', 'Checador en pausa', 'Presiona "Iniciar Checador" para reanudar la lectura.');
        }
    }

    document.getElementById('btnIniciarEscucha').addEventListener('click', () => ejecutarCicloEscucha());
    document.getElementById('btnDetenerEscucha').addEventListener('click', () => detenerEscucha(true));
    document.getElementById('btnReconectarLector').addEventListener('click', () => conectarLector());
    document.getElementById('btnSyncHuellas').addEventListener('click', () => sincronizarHuellas(true));
    document.getElementById('btnRefrescarHoy').addEventListener('click', () => cargarChequeosHoy());
    document.getElementById('inputFiltroFechaHoy')?.addEventListener('change', () => cargarChequeosHoy());
    document.getElementById('selectFiltroTurnoHoy')?.addEventListener('change', () => cargarChequeosHoy());
    if (selectUrl) {
        selectUrl.addEventListener('change', () => {
            driver.setConfiguredUrl(selectUrl.value);
            conectarLector();
        });
    }

    window.addEventListener('pagehide', () => {
        escuchando = false;
        if (abortCtrl) abortCtrl.abort();
        driver.cancelCapture();
    });

    // Inicialización automática
    (async () => {
        await Promise.all([conectarLector(), sincronizarHuellas(true), cargarChequeosHoy()]);
        setInterval(() => sincronizarHuellas(false), 60000);
        setInterval(() => cargarChequeosHoy(), 30000);
    })();
});
</script>
@endsection
