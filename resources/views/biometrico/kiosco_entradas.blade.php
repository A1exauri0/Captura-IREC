<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Checador de Asistencia · Captura-IREC</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body {
            background: #f1f5f9;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #0f172a;
        }
        .kiosk-shell {
            max-width: 760px;
            margin: 0 auto;
            padding: 1.75rem 1rem 2.5rem;
        }
        .kiosk-pulse {
            animation: kioskPulse 1.8s ease-in-out infinite;
        }
        @keyframes kioskPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(3, 77, 109, 0.35); }
            50% { box-shadow: 0 0 0 18px rgba(3, 77, 109, 0); }
        }
        .finger-ring {
            width: 140px;
            height: 140px;
            border-radius: 9999px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
            transition: all 0.25s ease;
        }
    </style>
</head>
<body>
<div class="kiosk-shell">
    <!-- Encabezado limpio con reloj del servidor y estado del lector -->
    <div class="card border-0 shadow-sm mb-3" style="border-radius: 14px;">
        <div class="card-body py-3 px-4 d-flex flex-wrap align-items-center justify-content-between" style="gap: 1rem;">
            <div>
                <div class="text-uppercase font-weight-bold" style="font-size: 11px; letter-spacing: .06em; color: #034d6d;">
                    <i class="fa-solid fa-fingerprint mr-1"></i> Registro de Entradas y Salidas
                </div>
                <div id="lblRelojHora" class="font-weight-bold mt-1" style="font-size: 2.15rem; line-height: 1.05; color: #034d6d; font-variant-numeric: tabular-nums;">--:--:--</div>
                <div id="lblRelojFecha" class="text-muted small text-capitalize mt-1">Sincronizando reloj del servidor...</div>
            </div>

            <div class="px-3 py-2 rounded border bg-light d-flex align-items-center" style="gap: 0.55rem;">
                <span id="dotLector" class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#94a3b8;"></span>
                <div>
                    <div class="small font-weight-bold text-dark" id="lblEstadoLector">Conectando lector...</div>
                    <div class="text-muted" style="font-size: 11px;" id="lblModeloLector">Lector biométrico local</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Estación única de registro de entrada -->
    <div class="card border-0 shadow-sm" style="border-radius: 14px;">
        <div class="card-body d-flex flex-column justify-content-between text-center p-4 p-md-5">
            <div>
                <div id="circuloHuella" class="finger-ring my-3" style="background: #e0f2fe; color: #034d6d; border: 3px solid #bae6fd;">
                    <i id="iconoHuella" class="fa-solid fa-fingerprint" style="font-size: 4.25rem;"></i>
                </div>

                <h3 id="lblTituloAccion" class="font-weight-bold text-dark mt-3 mb-1">Registro de Entrada y Salida</h3>
                <p id="lblSubtituloAccion" class="text-muted mb-4">Presiona "Iniciar Checador" y coloca tu dedo sobre el lector.</p>

                <div class="d-flex justify-content-center flex-wrap mb-4" style="gap: 0.6rem;">
                    <button type="button" id="btnIniciarEscucha" class="btn btn-primary btn-lg font-weight-bold px-5" style="background:#034d6d;border-color:#034d6d;border-radius:10px;">
                        <i class="fa-solid fa-play mr-2"></i> Iniciar Checador
                    </button>
                    <button type="button" id="btnDetenerEscucha" class="btn btn-outline-danger font-weight-bold px-4 d-none" style="border-radius:10px;">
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
                        <div class="font-weight-bold" style="font-size: 1.35rem;" id="resHora">—</div>
                        <div class="small text-muted" id="resEstatus">—</div>
                    </div>
                </div>
                <div class="mt-2 pt-2 border-top small font-weight-bold" id="resMensaje">—</div>
            </div>

            <!-- Aviso si no responde el lector local -->
            <div id="alertaConexionZkbio" class="alert alert-warning text-left small mt-3 mb-0 d-none">
                <div class="font-weight-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Lector no disponible en este equipo</div>
                <div id="txtErrorZkbio"></div>
            </div>
        </div>
    </div>
</div>

<!-- Overlay modal de bloqueo durante procesamiento / resultado -->
<div id="overlayKiosko" class="d-none" style="position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.72);backdrop-filter:blur(4px);display:none;align-items:center;justify-content:center;padding:1.5rem;">
    <div id="overlayKioskoCard" class="bg-white shadow-lg text-center p-4 p-md-5" style="max-width:460px;width:100%;border-radius:18px;border:3px solid #034d6d;">
        <div id="overlayKioskoIconWrap" class="mx-auto mb-3 d-flex align-items-center justify-content-center" style="width:92px;height:92px;border-radius:9999px;background:#e0f2fe;color:#034d6d;font-size:2.6rem;">
            <i id="overlayKioskoIcon" class="fa-solid fa-spinner fa-spin"></i>
        </div>
        <div id="overlayKioskoBadge" class="small text-uppercase font-weight-bold mb-1" style="letter-spacing:.08em;color:#034d6d;">PROCESANDO</div>
        <h3 id="overlayKioskoTitulo" class="font-weight-bold text-dark mb-2">Verificando huella...</h3>
        <p id="overlayKioskoMensaje" class="text-muted mb-2">Por favor retira el dedo del lector y espera un momento.</p>
        <div id="overlayKioskoExtra" class="small font-weight-bold text-secondary"></div>
    </div>
</div>

<script src="{{ asset('js/biometrico/zkbioonline.js') }}?v={{ filemtime(public_path('js/biometrico/zkbioonline.js')) }}"></script>
<script>
(function () {
    'use strict';

    const CSRF = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const ROUTES = {
        huellas: @json(route('checador.entradas.huellas')),
        registrar: @json(route('checador.entradas.registrar')),
    };
    const MATCH_THRESHOLD = {{ (int) $matchThreshold }};
    const INITIAL_SERVER_MS = Date.parse(@json($horaServidorIso)) || Date.now();
    let serverOffsetMs = INITIAL_SERVER_MS - Date.now();

    const driver = new window.ZKBioOnlineDriver();
    let gallery = [];
    let versionHash = null;
    let escuchando = false;
    let abortCtrl = null;
    let audioCtx = null;

    function reproducirTono(tipo) {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!audioCtx) audioCtx = new Ctx();
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            const now = audioCtx.currentTime;
            if (tipo === 'ok') {
                osc.frequency.setValueAtTime(880, now);
                osc.frequency.setValueAtTime(1174, now + 0.09);
                gain.gain.setValueAtTime(0.12, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.25);
                osc.start(now);
                osc.stop(now + 0.26);
            } else if (tipo === 'warn') {
                osc.frequency.setValueAtTime(520, now);
                gain.gain.setValueAtTime(0.12, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.25);
                osc.start(now);
                osc.stop(now + 0.26);
            } else {
                osc.frequency.setValueAtTime(260, now);
                osc.frequency.setValueAtTime(190, now + 0.12);
                gain.gain.setValueAtTime(0.14, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.3);
                osc.start(now);
                osc.stop(now + 0.32);
            }
        } catch (_) {}
    }

    function actualizarReloj() {
        const ahora = new Date(Date.now() + serverOffsetMs);
        const hh = String(ahora.getHours()).padStart(2, '0');
        const mm = String(ahora.getMinutes()).padStart(2, '0');
        const ss = String(ahora.getSeconds()).padStart(2, '0');
        document.getElementById('lblRelojHora').textContent = `${hh}:${mm}:${ss}`;
        document.getElementById('lblRelojFecha').textContent = ahora.toLocaleDateString('es-MX', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
    }

    function setEstadoLectorUi(ok, texto, detalle = '') {
        document.getElementById('dotLector').style.background = ok ? '#16a34a' : '#dc2626';
        document.getElementById('lblEstadoLector').textContent = texto;
        if (detalle) document.getElementById('lblModeloLector').textContent = detalle;
    }

    function setVisualEstado(modo, titulo, subtitulo) {
        const ring = document.getElementById('circuloHuella');
        const ico = document.getElementById('iconoHuella');
        ring.classList.remove('kiosk-pulse');

        if (modo === 'escuchando') {
            ring.style.background = '#e0f2fe';
            ring.style.color = '#034d6d';
            ring.style.borderColor = '#0284c7';
            ico.className = 'fa-solid fa-fingerprint';
            ring.classList.add('kiosk-pulse');
        } else if (modo === 'ok') {
            ring.style.background = '#dcfce7';
            ring.style.color = '#15803d';
            ring.style.borderColor = '#16a34a';
            ico.className = 'fa-solid fa-circle-check';
        } else if (modo === 'warn') {
            ring.style.background = '#fef9c3';
            ring.style.color = '#a16207';
            ring.style.borderColor = '#eab308';
            ico.className = 'fa-solid fa-circle-info';
        } else if (modo === 'error') {
            ring.style.background = '#fee2e2';
            ring.style.color = '#b91c1c';
            ring.style.borderColor = '#dc2626';
            ico.className = 'fa-solid fa-circle-xmark';
        } else {
            ring.style.background = '#f1f5f9';
            ring.style.color = '#475569';
            ring.style.borderColor = '#cbd5e1';
            ico.className = 'fa-solid fa-fingerprint';
        }

        document.getElementById('lblTituloAccion').textContent = titulo;
        document.getElementById('lblSubtituloAccion').textContent = subtitulo;
    }

    function mostrarTarjetaResultado(tipo, datos) {
        const card = document.getElementById('cardResultado');
        card.classList.remove('d-none');
        if (tipo === 'ok') {
            card.style.borderColor = '#16a34a';
            card.style.background = '#f0fdf4';
        } else if (tipo === 'warn') {
            card.style.borderColor = '#d97706';
            card.style.background = '#fffbeb';
        } else {
            card.style.borderColor = '#dc2626';
            card.style.background = '#fef2f2';
        }
        document.getElementById('resAccionBadge').textContent = datos.accion || '—';
        document.getElementById('resUsuarioNombre').textContent = datos.usuario || '—';
        document.getElementById('resTurnoDetalle').textContent = datos.turno || '';
        document.getElementById('resHora').textContent = datos.hora || '—';
        document.getElementById('resEstatus').textContent = datos.estatus || '';
        document.getElementById('resMensaje').textContent = datos.mensaje || '';
    }

    function mostrarOverlayKiosko(modo, badge, titulo, mensaje, extra = '') {
        const ov = document.getElementById('overlayKiosko');
        const card = document.getElementById('overlayKioskoCard');
        const wrap = document.getElementById('overlayKioskoIconWrap');
        const ico = document.getElementById('overlayKioskoIcon');
        const bdg = document.getElementById('overlayKioskoBadge');

        ov.classList.remove('d-none');
        ov.style.display = 'flex';
        bdg.textContent = badge;
        document.getElementById('overlayKioskoTitulo').textContent = titulo;
        document.getElementById('overlayKioskoMensaje').textContent = mensaje;
        document.getElementById('overlayKioskoExtra').textContent = extra;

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
            ico.className = 'fa-solid fa-circle-info';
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

    async function conectarLector() {
        setEstadoLectorUi(false, 'Conectando lector...', 'Buscando ZKBIOOnline...');
        const alerta = document.getElementById('alertaConexionZkbio');
        try {
            const info = await driver.connect();
            alerta.classList.add('d-none');
            setEstadoLectorUi(true, 'Lector conectado', info.deviceModel);
            return true;
        } catch (err) {
            setEstadoLectorUi(false, 'Sin conexión al lector', 'Verifica ZKBIOOnline y USB');
            document.getElementById('txtErrorZkbio').textContent = err.message;
            alerta.classList.remove('d-none');
            return false;
        }
    }

    async function sincronizarHuellas(forzar = false) {
        try {
            const params = new URLSearchParams({ formato: driver.templateFormat });
            if (!forzar && versionHash) params.set('version_hash', versionHash);
            const resp = await fetch(`${ROUTES.huellas}?${params.toString()}`, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (!data.sin_cambios && Array.isArray(data.huellas)) {
                gallery = data.huellas.filter(h => h && h.template);
                versionHash = data.version_hash || null;
            }
        } catch (_) {}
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
            setVisualEstado('escuchando', 'Coloca tu dedo en el lector', 'Esperando lectura para registrar entrada o salida...');

            try {
                const sample = await driver.captureSample({
                    timeoutMs: 20000,
                    signal: abortCtrl.signal,
                    onQuality: (q) => {
                        document.getElementById('lblSubtituloAccion').textContent = `Huella detectada (calidad ${q}%) · procesando...`;
                    },
                });

                // Bloquear inmediatamente el lector para evitar dobles lecturas
                await driver.cancelCapture();
                mostrarOverlayKiosko(
                    'procesando',
                    'PROCESANDO HUELLA',
                    'Identificando colaborador...',
                    'Retira el dedo del lector y espera un momento.',
                    `Verificando huellas...`
                );

                const match = await driver.identify1ToN(sample, gallery, MATCH_THRESHOLD);

                if (!match.matched) {
                    reproducirTono('error');
                    const horaTxt = new Date(Date.now() + serverOffsetMs).toLocaleTimeString('es-MX', { hour12: false });
                    setVisualEstado('error', 'Huella no reconocida', 'Coloca el dedo firmemente e intenta nuevamente.');
                    mostrarTarjetaResultado('error', {
                        accion: 'NO RECONOCIDA',
                        usuario: 'Huella no encontrada',
                        turno: '',
                        hora: horaTxt,
                        estatus: '',
                        mensaje: 'Intenta colocar nuevamente tu dedo en el centro del lector.',
                    });
                    mostrarOverlayKiosko(
                        'error',
                        'NO RECONOCIDA',
                        'Huella no reconocida',
                        'Coloca tu dedo firmemente e intenta de nuevo.',
                        ''
                    );
                } else {
                    document.getElementById('overlayKioskoTitulo').textContent = match.user_name;
                    document.getElementById('overlayKioskoExtra').textContent = 'Registrando chequeo...';

                    let resp = null;
                    let resData = {};
                    let netErr = null;
                    for (let attempt = 0; attempt < 2; attempt++) {
                        const ctrl = new AbortController();
                        let timedOut = false;
                        const timer = setTimeout(() => {
                            timedOut = true;
                            ctrl.abort();
                        }, 15000);
                        try {
                            resp = await fetch(ROUTES.registrar, {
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
                                }),
                            });
                            if (resp.status === 419) {
                                // Sesión CSRF expirada en kiosco abierto largo tiempo: recargar página tras avisar
                                setTimeout(() => window.location.reload(), 1800);
                                throw new Error('Sesión de kiosco renovándose (HTTP 419). Espera un segundo e intenta de nuevo.');
                            }
                            const raw = await resp.text();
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
                            netErr = null;
                            break;
                        } catch (err) {
                            netErr = timedOut
                                ? new Error('Tiempo de espera agotado al registrar entrada.')
                                : (err && err.name === 'TypeError'
                                    ? new Error('Error de red al registrar entrada (Failed to fetch). Intenta nuevamente.')
                                    : err);
                            if ((timedOut || (err && err.name === 'TypeError')) && attempt === 0) {
                                await new Promise(r => setTimeout(r, 600));
                                continue;
                            }
                            throw netErr;
                        } finally {
                            clearTimeout(timer);
                        }
                    }

                    if (resp.ok && resData.ok) {
                        const accion = resData.accion || 'entrada';
                        const horaServTxt = resData.hora_servidor ? String(resData.hora_servidor).slice(11, 19) : '';
                        const horaEntTxt = resData.asistencia?.hora_entrada || horaServTxt;
                        const horaSalTxt = resData.asistencia?.hora_salida || horaServTxt;
                        const nombre = resData.usuario?.name || match.user_name;
                        const turno = resData.usuario?.turno || '';

                        if (accion === 'salida') {
                            reproducirTono('ok');
                            const tiempoLab = resData.asistencia?.horas_trabajadas_texto || '';
                            setVisualEstado('ok', 'SALIDA REGISTRADA', `${nombre} · ${horaSalTxt}`);
                            mostrarTarjetaResultado('ok', {
                                accion: 'SALIDA REGISTRADA',
                                usuario: nombre,
                                turno: `Turno: ${turno}`,
                                hora: horaSalTxt,
                                estatus: tiempoLab ? `Laborado: ${tiempoLab}` : (resData.asistencia?.estatus_etiqueta || ''),
                                mensaje: resData.mensaje || 'Salida registrada correctamente.',
                            });
                            mostrarOverlayKiosko(
                                'ok',
                                'SALIDA REGISTRADA',
                                nombre,
                                resData.mensaje || 'Salida registrada correctamente.',
                                `Turno: ${turno} · Salida: ${horaSalTxt}${tiempoLab ? ' · ' + tiempoLab : ''}`
                            );
                        } else if (accion === 'salida_no_permitida_aun') {
                            reproducirTono('warn');
                            const salEsp = resData.hora_salida_esperada || '';
                            setVisualEstado('warn', 'Salida aún no permitida', resData.mensaje || 'Aún no es tu hora de salida.');
                            mostrarTarjetaResultado('warn', {
                                accion: 'SALIDA AÚN NO PERMITIDA',
                                usuario: nombre,
                                turno: `Turno: ${turno}`,
                                hora: horaServTxt || horaEntTxt,
                                estatus: salEsp ? `Salida desde: ${salEsp}` : '',
                                mensaje: resData.mensaje || 'Solo puedes registrar salida a partir de tu hora de salida.',
                            });
                            mostrarOverlayKiosko(
                                'warn',
                                'SALIDA AÚN NO PERMITIDA',
                                nombre,
                                resData.mensaje || 'Solo puedes registrar salida a partir de la hora de salida de tu turno.',
                                salEsp ? `Turno: ${turno} · Salida a partir de ${salEsp}` : `Turno: ${turno}`
                            );
                        } else if (accion === 'jornada_completa') {
                            reproducirTono('warn');
                            setVisualEstado('warn', 'Jornada completa', resData.mensaje || 'Tu entrada y salida de hoy ya fueron registradas.');
                            mostrarTarjetaResultado('warn', {
                                accion: 'JORNADA COMPLETA',
                                usuario: nombre,
                                turno: `Turno: ${turno}`,
                                hora: horaSalTxt,
                                estatus: resData.asistencia?.horas_trabajadas_texto ? `Laborado: ${resData.asistencia.horas_trabajadas_texto}` : '',
                                mensaje: resData.mensaje || 'Ya completaste tu entrada y salida de hoy.',
                            });
                            mostrarOverlayKiosko(
                                'warn',
                                'JORNADA COMPLETA',
                                nombre,
                                resData.mensaje || 'Tu jornada de hoy ya está completa.',
                                `Entrada: ${horaEntTxt} · Salida: ${horaSalTxt}`
                            );
                        } else if (accion === 'entrada_ya_registrada' || accion === 'antirebote') {
                            reproducirTono('warn');
                            setVisualEstado('warn', 'Entrada ya registrada', resData.mensaje || 'Tu entrada de hoy ya quedó registrada.');
                            mostrarTarjetaResultado('warn', {
                                accion: 'ENTRADA YA REGISTRADA',
                                usuario: nombre,
                                turno: `Turno: ${turno}`,
                                hora: horaEntTxt,
                                estatus: resData.asistencia?.estatus_etiqueta || '',
                                mensaje: resData.mensaje || 'Tu entrada de hoy ya fue registrada.',
                            });
                            mostrarOverlayKiosko(
                                'warn',
                                'ENTRADA YA REGISTRADA',
                                nombre,
                                resData.mensaje || 'Tu entrada de hoy ya fue registrada anteriormente.',
                                `Entrada registrada: ${horaEntTxt}`
                            );
                        } else {
                            const esRetardo = resData.estatus === 'retardo';
                            reproducirTono(esRetardo ? 'warn' : 'ok');
                            const tipoUi = esRetardo ? 'warn' : 'ok';
                            const badgeTxt = esRetardo ? 'ENTRADA CON RETARDO' : 'ENTRADA REGISTRADA';
                            setVisualEstado(tipoUi, badgeTxt, `${nombre} · ${horaEntTxt}`);
                            mostrarTarjetaResultado(tipoUi, {
                                accion: badgeTxt,
                                usuario: nombre,
                                turno: `Turno: ${turno}`,
                                hora: horaEntTxt,
                                estatus: resData.asistencia?.estatus_etiqueta || '',
                                mensaje: resData.mensaje || 'Entrada registrada correctamente.',
                            });
                            mostrarOverlayKiosko(
                                tipoUi,
                                badgeTxt,
                                nombre,
                                resData.mensaje || 'Entrada registrada correctamente.',
                                `Turno: ${turno} · ${horaEntTxt}`
                            );
                        }
                    } else {
                        reproducirTono('error');
                        const errMsg = resData.mensaje || resData.error || 'No se pudo registrar el chequeo.';
                        setVisualEstado('error', 'No se pudo registrar', errMsg);
                        mostrarOverlayKiosko('error', 'ERROR', match.user_name, errMsg, '');
                    }
                }

                // Pausa de enfriamiento (3.5s) antes de habilitar la siguiente lectura
                await new Promise(r => setTimeout(r, 3500));
                ocultarOverlayKiosko();
            } catch (err) {
                ocultarOverlayKiosko();
                if (err && err.name === 'AbortError') break;
                if (err && err.code === 'TIMEOUT') continue;
                reproducirTono('error');
                setVisualEstado('error', 'Error de lectura', err.message || 'Fallo de comunicación con el lector.');
                await new Promise(r => setTimeout(r, 2500));
            }
        }

        detenerEscucha();
    }

    function detenerEscucha() {
        escuchando = false;
        ocultarOverlayKiosko();
        if (abortCtrl) {
            try { abortCtrl.abort(); } catch (_) {}
            abortCtrl = null;
        }
        driver.cancelCapture();
        document.getElementById('btnIniciarEscucha').classList.remove('d-none');
        document.getElementById('btnDetenerEscucha').classList.add('d-none');
        setVisualEstado('idle', 'Registro de Entrada y Salida', 'Presiona "Iniciar Checador" y coloca tu dedo sobre el lector.');
    }

    document.getElementById('btnIniciarEscucha').addEventListener('click', () => {
        if (!escuchando) ejecutarCicloEscucha();
    });
    document.getElementById('btnDetenerEscucha').addEventListener('click', detenerEscucha);
    window.addEventListener('beforeunload', () => {
        escuchando = false;
        driver.cancelCapture();
    });

    actualizarReloj();
    setInterval(actualizarReloj, 1000);
    conectarLector();
    sincronizarHuellas(true);
    setInterval(() => sincronizarHuellas(false), 60000);
})();
</script>
</body>
</html>
