@php
    $usuarioActual = auth()->user();
    $esAdminOSupervisor = $usuarioActual && $usuarioActual->hasAnyRole(['superadmin', 'administrador', 'Supervisor - IREC', 'Supervisor - CIS']);

    $desdeRecientes = now()->subHours(24);

    $pendientesAuthCount = \App\Models\PeticionAutorizacion::where('estado', 'pendiente')
        ->where('created_at', '>=', $desdeRecientes)
        ->count();

    $pendientesIncCount = 0;
    try {
        foreach (['auditoria_registros', 'auditoria_sellos', 'auditoria_notarias', 'auditoria_catastro'] as $tblInc) {
            if (\Illuminate\Support\Facades\Schema::hasColumn($tblInc, 'inconsistencia_codigo')) {
                $qInc = \Illuminate\Support\Facades\DB::table($tblInc)
                    ->whereNotNull('inconsistencia_codigo')
                    ->where(function ($q) {
                        $q->whereNull('inconsistencia_estado')->orWhere('inconsistencia_estado', 'pendiente');
                    });
                if (\Illuminate\Support\Facades\Schema::hasColumn($tblInc, 'created_at')) {
                    $qInc->where('created_at', '>=', $desdeRecientes);
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn($tblInc, 'fecha_hora')) {
                    $qInc->where('fecha_hora', '>=', $desdeRecientes);
                }
                $pendientesIncCount += $qInc->count();
            }
        }
    } catch (\Throwable $e) {}
    $pendientesAuthCount += $pendientesIncCount;

    $notificacionesRecientes = \App\Models\PeticionAutorizacion::with('solicitante:id,name,user')
        ->where('created_at', '>=', $desdeRecientes)
        ->orderByRaw("CASE WHEN estado = 'pendiente' THEN 0 ELSE 1 END")
        ->orderByDesc('id')
        ->limit(8)
        ->get();
@endphp

<header id="app-navbar">
    <div class="d-flex align-items-center" style="gap: 14px;">
        <button type="button" id="btn-toggle-sidebar" class="btn btn-sm btn-light border text-slate-700 px-2.5 py-1.5" title="Mostrar / Ocultar Menú">
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="d-none d-sm-flex flex-column">
            <span class="font-weight-bold text-slate-800 text-sm">@yield('titulo', 'Digitalización Chiapas 2026')</span>
            <span class="text-xs text-muted">Trazabilidad y Validación Documental</span>
        </div>
    </div>

    <div class="d-flex align-items-center" style="gap: 12px;">

        <!-- Botón Conexión Directa VPN (compartido por IndexedDB con Estación de Captura y Validador Muestreo) -->
        <button type="button"
                id="btnNavbarVpnDirecto"
                class="btn btn-sm btn-outline-primary d-flex align-items-center font-weight-bold px-2.5 py-1.5"
                style="gap: 6px; border-radius: 8px;"
                title="Conectar carpeta compartida por VPN para visualizar PDFs directamente">
            <i class="fa-solid fa-network-wired"></i>
            <span id="lblNavbarVpnDirecto" class="d-none d-md-inline">VPN Directo</span>
        </button>
        <input type="file" id="inputNavbarVpnFallback" webkitdirectory directory multiple class="d-none">

        <!-- Botón de Notificaciones con lista desplegable -->
        <div class="dropdown">
            <button type="button"
                    id="btnNotificacionesNavbar"
                    class="btn btn-sm btn-light border position-relative d-flex align-items-center justify-content-center px-2.5 py-1.5 text-slate-700"
                    data-toggle="dropdown"
                    aria-haspopup="true"
                    aria-expanded="false"
                    title="Notificaciones">
                <i class="fa-regular fa-bell text-base"></i>
                <span id="navbarAuthPendientesCount"
                      class="badge badge-pill badge-danger position-absolute"
                      style="top: -6px; right: -6px; font-size: 0.65rem; {{ $pendientesAuthCount > 0 ? 'display:inline-block;' : 'display:none;' }}">
                    {{ $pendientesAuthCount }}
                </span>
            </button>

            <div class="dropdown-menu dropdown-menu-right shadow-lg border rounded-xl p-0 mt-2"
                 aria-labelledby="btnNotificacionesNavbar"
                 style="width: 340px; max-width: 92vw; overflow: hidden;">
                <div class="px-3 py-2.5 bg-slate-50 border-bottom d-flex align-items-center justify-content-between">
                    <span class="font-weight-bold text-xs uppercase text-slate-700">
                        <i class="fa-solid fa-bell text-sky-700 mr-1.5"></i> Recientes (24h)
                    </span>
                    <div class="d-flex align-items-center" style="gap: 6px;">
                        <button type="button" onclick="event.stopPropagation(); window.reproducirSonidoAutorizacion?.(true);"
                                class="btn btn-xs btn-light border px-1.5 py-0 text-slate-600"
                                title="Probar / activar sonido de alertas">
                            <i class="fa-solid fa-volume-high" style="font-size: 0.7rem;"></i>
                        </button>
                        <span id="navbarNotifBadgeText" class="badge badge-info">
                            {{ $pendientesAuthCount }} pendientes
                        </span>
                    </div>
                </div>

                <div id="navbarNotifList" class="custom-scroll" style="max-height: 310px; overflow-y: auto;">
                    @forelse($notificacionesRecientes as $notif)
                        <a href="{{ route('admin.autorizaciones.index') }}"
                           class="dropdown-item py-2.5 px-3 border-bottom d-flex align-items-start text-wrap"
                           style="gap: 10px; white-space: normal;">
                            <div class="mt-0.5">
                                @if($notif->estado === 'pendiente')
                                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-amber-100 text-amber-700" style="width: 28px; height: 28px;">
                                        <i class="fa-solid fa-clock text-xs"></i>
                                    </span>
                                @elseif($notif->estado === 'autorizada')
                                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-emerald-100 text-emerald-700" style="width: 28px; height: 28px;">
                                        <i class="fa-solid fa-check text-xs"></i>
                                    </span>
                                @else
                                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-rose-100 text-rose-700" style="width: 28px; height: 28px;">
                                        <i class="fa-solid fa-xmark text-xs"></i>
                                    </span>
                                @endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="font-weight-bold text-xs text-slate-800 text-truncate">
                                        {{ $notif->solicitante->name ?? ('Usuario #' . $notif->user_id) }}
                                    </span>
                                    <span class="text-muted" style="font-size: 10px;">
                                        {{ $notif->created_at ? $notif->created_at->diffForHumans() : '' }}
                                    </span>
                                </div>
                                <div class="text-xs text-slate-600 mt-0.5">
                                    <strong>{{ $notif->tipo_peticion }}</strong> — {{ $notif->archivo_nombre ?: ($notif->lote ?: 'Solicitud general') }}
                                </div>
                            </div>
                        </a>
                    @empty
                        <div class="py-4 px-3 text-center text-muted text-xs" id="navbarNotifEmpty">
                            <i class="fa-regular fa-bell-slash d-block mb-1 text-lg text-slate-300"></i>
                            Sin notificaciones recientes.
                        </div>
                    @endforelse
                </div>

                <div class="px-3 py-2 bg-slate-50 border-top d-flex justify-content-between align-items-center">
                    @if($esAdminOSupervisor)
                        <a href="{{ route('admin.autorizaciones.index') }}" class="text-xs font-weight-bold text-sky-700 text-decoration-none">
                            Autorizaciones
                        </a>
                        <a href="{{ route('admin.autorizaciones.historial') }}" class="text-xs font-weight-bold text-slate-600 text-decoration-none">
                            Historial
                        </a>
                    @endif
                    <a href="{{ route('admin.inconsistencias.index') }}" class="text-xs font-weight-bold text-amber-700 text-decoration-none">
                        Inconsistencias ({{ $pendientesIncCount }}) <i class="fa-solid fa-arrow-right ml-1"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- Usuario autenticado -->
        @auth
            <div class="dropdown">
                <button class="btn btn-sm btn-light border d-flex align-items-center px-2.5 py-1.5 dropdown-toggle" type="button" data-toggle="dropdown">
                    <i class="fa-solid fa-circle-user text-sky-700 text-lg mr-2"></i>
                    <div class="text-left d-none d-sm-block mr-1" style="line-height: 1.15;">
                        <div class="font-weight-bold text-xs text-slate-800">{{ $usuarioActual->name ?? $usuarioActual->user }}</div>
                        <div class="text-muted" style="font-size: 10px;">
                            Turno: {{ $usuarioActual->turnoRelacion->nombre ?? $usuarioActual->turno ?? 'Matutino' }}
                        </div>
                    </div>
                </button>
                <div class="dropdown-menu dropdown-menu-right shadow-lg border-0 rounded-xl mt-2">
                    @if($esAdminOSupervisor)
                        <a class="dropdown-item py-2 text-sm" href="{{ route('admin.turnos.index') }}">
                            <i class="fa-solid fa-user-clock mr-2 text-sky-600"></i> Turnos Adaptativos
                        </a>
                        <a class="dropdown-item py-2 text-sm" href="{{ route('admin.autorizaciones.index') }}">
                            <i class="fa-solid fa-shield-halved mr-2 text-amber-600"></i> Autorizaciones
                        </a>
                        <a class="dropdown-item py-2 text-sm" href="{{ route('admin.autorizaciones.historial') }}">
                            <i class="fa-solid fa-clock-rotate-left mr-2 text-emerald-600"></i> Autorizaciones Realizadas
                        </a>
                        <div class="dropdown-divider"></div>
                    @endif
                    <a class="dropdown-item py-2 text-sm text-danger font-weight-bold" href="{{ route('logout') }}"
                       onclick="event.preventDefault(); document.getElementById('navbar-logout-form').submit();">
                        <i class="fa-solid fa-right-from-bracket mr-2"></i> Cerrar Sesión
                    </a>
                    <form id="navbar-logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                        @csrf
                    </form>
                </div>
            </div>
        @endauth
    </div>
</header>

<script>
    (function () {
        const VPN_IDB_NAME = 'captura_irec_vpn_db';
        const VPN_IDB_STORE = 'handles';
        const VPN_IDB_KEY = 'vpn_dir_handle';

        let vpnDirHandle = null;
        let vpnHandlePendiente = null;
        let vpnArchivosMapa = null;

        function abrirVpnIdb() {
            return new Promise((resolve) => {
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

        async function guardarHandle(handle) {
            try {
                const db = await abrirVpnIdb();
                if (!db) return;
                await new Promise((resolve) => {
                    const tx = db.transaction(VPN_IDB_STORE, 'readwrite');
                    tx.objectStore(VPN_IDB_STORE).put(handle, VPN_IDB_KEY);
                    tx.oncomplete = resolve;
                    tx.onerror = resolve;
                });
                db.close();
            } catch (_) {}
        }

        async function leerHandle() {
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

        async function eliminarHandle() {
            try {
                const db = await abrirVpnIdb();
                if (!db) return;
                await new Promise((resolve) => {
                    const tx = db.transaction(VPN_IDB_STORE, 'readwrite');
                    tx.objectStore(VPN_IDB_STORE).delete(VPN_IDB_KEY);
                    tx.oncomplete = resolve;
                    tx.onerror = resolve;
                });
                db.close();
            } catch (_) {}
        }

        function actualizarUiNavbarVpn() {
            const btn = document.getElementById('btnNavbarVpnDirecto');
            const lbl = document.getElementById('lblNavbarVpnDirecto');
            if (!btn || !lbl) return;
            const conectado = !!(vpnDirHandle || (vpnArchivosMapa && vpnArchivosMapa.size > 0));
            if (conectado) {
                btn.className = 'btn btn-sm btn-success d-flex align-items-center font-weight-bold px-2.5 py-1.5';
                lbl.textContent = 'VPN Directo ✓';
            } else if (vpnHandlePendiente) {
                btn.className = 'btn btn-sm btn-warning d-flex align-items-center font-weight-bold px-2.5 py-1.5';
                lbl.textContent = 'Reconectar VPN';
            } else {
                btn.className = 'btn btn-sm btn-outline-primary d-flex align-items-center font-weight-bold px-2.5 py-1.5';
                lbl.textContent = 'VPN Directo';
            }
        }

        function notificarCambioVpn() {
            actualizarUiNavbarVpn();
            window.dispatchEvent(new CustomEvent('vpn-directo-cambiado', {
                detail: { conectado: !!(vpnDirHandle || (vpnArchivosMapa && vpnArchivosMapa.size > 0)) }
            }));
        }

        async function obtenerSubdir(dirHandle, nombre) {
            try {
                return await dirHandle.getDirectoryHandle(nombre);
            } catch (_) {
                const target = nombre.toLowerCase();
                for await (const [k, h] of dirHandle.entries()) {
                    if (h.kind === 'directory' && k.toLowerCase() === target) return h;
                }
                return null;
            }
        }

        async function obtenerArchivo(dirHandle, nombre) {
            try {
                const fh = await dirHandle.getFileHandle(nombre);
                return await fh.getFile();
            } catch (_) {
                const target = nombre.toLowerCase();
                for await (const [k, h] of dirHandle.entries()) {
                    if (h.kind === 'file' && k.toLowerCase() === target) return await h.getFile();
                }
                return null;
            }
        }

        async function recorrerRuta(dirHandle, segs) {
            let actual = dirHandle;
            for (let i = 0; i < segs.length - 1; i++) {
                actual = await obtenerSubdir(actual, segs[i]);
                if (!actual) return null;
            }
            const file = await obtenerArchivo(actual, segs[segs.length - 1]);
            if (!file || file.size <= 100) return null;
            return new Blob([await file.arrayBuffer()], { type: 'application/pdf' });
        }

        async function leerPdf(rutaOrigen) {
            if (!rutaOrigen) return null;
            const norm = String(rutaOrigen).replace(/\\/g, '/').replace(/^\/+/, '');
            const partes = norm.split('/').filter(Boolean);
            if (partes.length < 1) return null;

            if (vpnDirHandle) {
                const nombreRaiz = (vpnDirHandle.name || '').toLowerCase();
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
                if (partes.length >= 2) {
                    intentos.push(partes.slice(-2));
                }
                intentos.push([partes[partes.length - 1]]);

                for (const segs of intentos) {
                    const blob = await recorrerRuta(vpnDirHandle, segs);
                    if (blob && blob.size > 100) return blob;
                }
            }

            if (vpnArchivosMapa && vpnArchivosMapa.size > 0) {
                const nomArchivo = partes[partes.length - 1].toLowerCase();
                const carpetaPadre = partes.length >= 2 ? partes[partes.length - 2].toLowerCase() : '';
                const f = (carpetaPadre && vpnArchivosMapa.get(`${carpetaPadre}/${nomArchivo}`)) || vpnArchivosMapa.get(nomArchivo) || null;
                if (f && f.size > 100) {
                    return new Blob([await f.arrayBuffer()], { type: 'application/pdf' });
                }
            }
            return null;
        }

        async function restaurar() {
            if (vpnDirHandle) return true;
            const saved = await leerHandle();
            if (!saved || typeof saved.queryPermission !== 'function') {
                actualizarUiNavbarVpn();
                return false;
            }
            try {
                const perm = await saved.queryPermission({ mode: 'read' });
                if (perm === 'granted') {
                    vpnDirHandle = saved;
                    vpnHandlePendiente = null;
                    notificarCambioVpn();
                    return true;
                } else if (perm === 'prompt') {
                    vpnHandlePendiente = saved;
                    actualizarUiNavbarVpn();
                }
            } catch (_) {}
            return false;
        }

        async function conectarODesconectar(forzarConectar = false) {
            if (!forzarConectar && (vpnDirHandle || (vpnArchivosMapa && vpnArchivosMapa.size > 0))) {
                vpnDirHandle = null;
                vpnHandlePendiente = null;
                vpnArchivosMapa = null;
                await eliminarHandle();
                notificarCambioVpn();
                return false;
            }

            if (vpnHandlePendiente && typeof vpnHandlePendiente.requestPermission === 'function') {
                try {
                    const perm = await vpnHandlePendiente.requestPermission({ mode: 'read' });
                    if (perm === 'granted') {
                        vpnDirHandle = vpnHandlePendiente;
                        vpnHandlePendiente = null;
                        notificarCambioVpn();
                        return true;
                    }
                } catch (_) {}
            }

            if (typeof window.showDirectoryPicker === 'function') {
                try {
                    const handle = await window.showDirectoryPicker({ mode: 'read' });
                    vpnDirHandle = handle;
                    vpnHandlePendiente = null;
                    vpnArchivosMapa = null;
                    await guardarHandle(handle);
                    notificarCambioVpn();
                    return true;
                } catch (err) {
                    if (err && err.name === 'AbortError') return false;
                }
            } else if (!window.isSecureContext && typeof Swal !== 'undefined') {
                const res = await Swal.fire({
                    icon: 'info',
                    title: 'Conexión VPN Directo requiere HTTPS o localhost',
                    html: `Tu navegador desactiva <code>showDirectoryPicker</code> en <code>${window.location.origin}</code> porque no es un contexto seguro (HTTP).<br><br>
                           Para usar <strong>VPN Directo</strong> en local, abre el sitio con <strong>HTTPS</strong> (<code>https://${window.location.host}</code>) o en <code>http://localhost</code>.<br>
                           <small class="text-muted">También puedes usar el selector clásico de carpeta (solo recomendado para carpetas pequeñas).</small>`,
                    showCancelButton: true,
                    confirmButtonText: 'Usar selector clásico',
                    cancelButtonText: 'Entendido',
                    confirmButtonColor: '#034d6d',
                });
                if (!res.isConfirmed) return false;
            }

            const inputFallback = document.getElementById('inputNavbarVpnFallback');
            if (inputFallback) {
                inputFallback.click();
            }
            return false;
        }

        window.VpnDirectoGlobal = {
            restaurar,
            conectarODesconectar,
            leerPdf,
            estaConectado: () => !!(vpnDirHandle || (vpnArchivosMapa && vpnArchivosMapa.size > 0)),
        };

        document.addEventListener('DOMContentLoaded', function () {
            const btn = document.getElementById('btnNavbarVpnDirecto');
            const inputFallback = document.getElementById('inputNavbarVpnFallback');

            btn?.addEventListener('click', () => conectarODesconectar(false));
            inputFallback?.addEventListener('change', () => {
                const files = Array.from(inputFallback.files || []);
                if (!files.length) return;
                const mapa = new Map();
                for (const f of files) {
                    const rel = (f.webkitRelativePath || f.name || '').replace(/\\/g, '/').toLowerCase();
                    const p = rel.split('/').filter(Boolean);
                    const nom = p[p.length - 1];
                    if (p.length >= 2) mapa.set(`${p[p.length - 2]}/${nom}`, f);
                    if (!mapa.has(nom)) mapa.set(nom, f);
                }
                vpnArchivosMapa = mapa;
                vpnDirHandle = null;
                notificarCambioVpn();
                inputFallback.value = '';
            });

            restaurar();
        });
    })();

    document.addEventListener('DOMContentLoaded', function () {
        // Audio de notificación: usa public/audio/autorizacion.wav con respaldo Web Audio API
        const URL_AUDIO_NOTIF = "{{ asset('audio/autorizacion.wav') }}";
        let audioNotifEl = null;
        let authAudioCtx = null;
        let ultimoSonidoAuthTs = 0;

        function obtenerAudioEl() {
            if (!audioNotifEl) {
                audioNotifEl = new Audio(URL_AUDIO_NOTIF);
                audioNotifEl.preload = 'auto';
                audioNotifEl.volume = 1.0;
            }
            return audioNotifEl;
        }

        function asegurarAudioCtx() {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return null;
            if (!authAudioCtx) {
                try { authAudioCtx = new Ctx(); } catch (_) { return null; }
            }
            if (authAudioCtx && authAudioCtx.state === 'suspended') {
                authAudioCtx.resume().catch(() => {});
            }
            return authAudioCtx;
        }

        // Desbloquear reproducción en la primera interacción del usuario
        ['pointerdown', 'click', 'keydown', 'touchstart'].forEach(ev => {
            document.addEventListener(ev, () => {
                obtenerAudioEl().load();
                asegurarAudioCtx();
            }, { once: true, passive: true });
        });

        window.reproducirSonidoAutorizacion = async function (forzarPrueba = false) {
            const ahora = Date.now();
            if (!forzarPrueba && (ahora - ultimoSonidoAuthTs < 1500)) return; // Evitar doble sonido
            ultimoSonidoAuthTs = ahora;

            // 1. Intentar reproducir public/audio/autorizacion.wav
            try {
                const el = obtenerAudioEl();
                el.pause();
                el.currentTime = 0;
                await el.play();
                return;
            } catch (_) {
                // Fallback a timbre Web Audio API si falla el archivo o autoplay
            }

            const ctx = asegurarAudioCtx();
            if (!ctx) return;
            try {
                if (ctx.state === 'suspended') {
                    await ctx.resume();
                }
                const now = ctx.currentTime + 0.02;
                const notas = [
                    { freq: 880.0,   start: 0.00, dur: 0.18, vol: 0.55 },
                    { freq: 1174.66, start: 0.18, dur: 0.24, vol: 0.60 },
                    { freq: 1318.51, start: 0.44, dur: 0.32, vol: 0.55 },
                ];
                notas.forEach(n => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'triangle';
                    osc.frequency.setValueAtTime(n.freq, now + n.start);
                    gain.gain.setValueAtTime(0.001, now + n.start);
                    gain.gain.linearRampToValueAtTime(n.vol, now + n.start + 0.02);
                    gain.gain.exponentialRampToValueAtTime(0.0001, now + n.start + n.dur);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(now + n.start);
                    osc.stop(now + n.start + n.dur + 0.03);
                });
            } catch (_) {}
        };

        function agregarNotificacionNavbar(peticion) {
            const badge = document.getElementById('navbarAuthPendientesCount');
            const badgeText = document.getElementById('navbarNotifBadgeText');
            const list = document.getElementById('navbarNotifList');
            const empty = document.getElementById('navbarNotifEmpty');

            if (badge) {
                const actual = parseInt(badge.textContent || '0', 10) || 0;
                const nuevo = actual + 1;
                badge.textContent = nuevo;
                badge.style.display = 'inline-block';
                if (badgeText) badgeText.textContent = nuevo + ' pendientes';
            }
            if (empty) empty.remove();
            if (list) {
                const html = `
                    <a href="{{ route('admin.autorizaciones.index') }}" class="dropdown-item py-2.5 px-3 border-bottom d-flex align-items-start text-wrap bg-amber-50/40" style="gap: 10px; white-space: normal;">
                        <div class="mt-0.5">
                            <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-amber-100 text-amber-700" style="width: 28px; height: 28px;">
                                <i class="fa-solid fa-clock text-xs"></i>
                            </span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="font-weight-bold text-xs text-slate-800 text-truncate">${peticion.capturista || 'Capturista'}</span>
                                <span class="text-muted" style="font-size: 10px;">Ahora</span>
                            </div>
                            <div class="text-xs text-slate-600 mt-0.5">
                                <strong>${peticion.tipo_peticion || 'Autorización'}</strong> — ${peticion.archivo_nombre || peticion.lote || 'Solicitud'}
                            </div>
                        </div>
                    </a>`;
                list.insertAdjacentHTML('afterbegin', html);
                while (list.children.length > 8) {
                    list.lastElementChild.remove();
                }
            }
        }

        if (typeof window.Echo !== 'undefined') {
            try {
                window.Echo.channel('autorizaciones-captura')
                    .listen('.peticion.actualizada', function (e) {
                        if (e.evento === 'nueva_peticion') {
                            if (typeof window.reproducirSonidoAutorizacion === 'function') {
                                window.reproducirSonidoAutorizacion();
                            }
                            agregarNotificacionNavbar(e.peticion || {});
                            if (typeof Swal !== 'undefined') {
                                Swal.fire({
                                    toast: true,
                                    position: 'top-end',
                                    icon: 'info',
                                    title: `Nueva petición de ${e.peticion.capturista} (${e.peticion.tipo_peticion})`,
                                    showConfirmButton: true,
                                    confirmButtonText: 'Ver',
                                    timer: 6000
                                }).then((r) => {
                                    if (r.isConfirmed) {
                                        window.location.href = "{{ route('admin.autorizaciones.index') }}";
                                    }
                                });
                            }
                        }
                    })
                    .listen('.inconsistencia.reportada', function (e) {
                        const inc = e.inconsistencia || {};
                        if (typeof window.reproducirSonidoAutorizacion === 'function') {
                            window.reproducirSonidoAutorizacion();
                        }
                        agregarNotificacionNavbar({
                            capturista: inc.capturista || 'Capturista',
                            tipo_peticion: 'Inconsistencia ' + (inc.inconsistencia_codigo || ''),
                            archivo_nombre: inc.archivo_original || inc.lote || 'Archivo'
                        });
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                toast: true,
                                position: 'top-end',
                                icon: 'warning',
                                title: `Inconsistencia ${inc.inconsistencia_codigo || ''} reportada por ${inc.capturista || 'Capturista'}`,
                                showConfirmButton: true,
                                confirmButtonText: 'Revisar',
                                timer: 7000
                            }).then((r) => {
                                if (r.isConfirmed) {
                                    window.location.href = "{{ route('admin.inconsistencias.index') }}";
                                }
                            });
                        }
                    });
            } catch (err) {}
        }
    });
</script>
