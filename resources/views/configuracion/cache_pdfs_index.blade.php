@extends('layouts.crud')

@section('titulo', 'Control de Caché de PDFs (SSD)')
@section('crud_modulo', 'Administración del Servidor')
@section('crud_titulo', 'Caché SSD de PDFs y Precarga de Turno')
@section('crud_subtitulo', 'Monitorea el estado en disco, la cola ordenada según IndiceArchivosBridgeController, re-cachea archivos o limpia espacio.')

@section('crud_acciones')
    <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
        <span id="badgeWsCache" class="badge badge-secondary px-2 py-2 d-inline-flex align-items-center" style="gap: 6px;" title="Estado de conexión en tiempo real vía Laravel Reverb">
            <i class="fa-solid fa-circle" style="font-size: 8px;"></i>
            <span>Conectando WebSocket...</span>
        </span>
        <span id="lblUltimaAct" class="text-xs text-muted font-monospace mr-1">—</span>
        <button type="button" id="btnPurgarExcedentes" class="btn btn-outline-warning btn-sm text-dark font-weight-bold">
            <i class="fa-solid fa-broom mr-1"></i> Purgar Expirados
        </button>
        <button type="button" id="btnLimpiarTodo" class="btn btn-outline-danger btn-sm font-weight-bold">
            <i class="fa-solid fa-trash-can mr-1"></i> Limpiar No Activos
        </button>
    </div>
@endsection

@section('contenido')
    <!-- Alertas dinámicas -->
    <div id="alertaCache" class="alert d-none mb-3" role="alert"></div>

    <!-- Tarjetas KPI -->
    <div class="row mb-3">
        <div class="col-md-3 mb-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-xs font-weight-bold text-uppercase text-muted">Uso en Disco SSD</span>
                        <i class="fa-solid fa-hard-drive text-sky-700"></i>
                    </div>
                    <div class="h5 font-weight-bold mb-1">
                        <span id="kpiTotalMb">{{ $stats['total_mb'] }}</span> MB
                        <small class="text-muted font-weight-normal">/ {{ $stats['max_mb'] }} MB</small>
                    </div>
                    <div class="progress mb-1" style="height: 6px;">
                        <div id="barraUsoDisco" class="progress-bar bg-info" style="width: 0%;"></div>
                    </div>
                    <div class="text-xs text-muted">
                        <strong id="kpiCountDisco">{{ $stats['count'] }}</strong> archivos PDF en disco
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 mb-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-xs font-weight-bold text-uppercase text-muted">Semáforo y Velocidad</span>
                        <i class="fa-solid fa-gauge-high text-primary"></i>
                    </div>
                    <div class="h5 font-weight-bold mb-1 d-flex align-items-baseline justify-content-between">
                        <span>
                            <span id="kpiSlotsOcupados">{{ $semaforo['ocupados'] }}</span> / <span id="kpiSlotsMax">{{ $semaforo['max_slots'] }}</span>
                            <small class="text-muted font-weight-normal">activas</small>
                        </span>
                        <span id="kpiVelocidadActual" class="badge badge-light border text-primary font-monospace" style="font-size: 12px;">0 KB/s</span>
                    </div>
                    <div class="text-xs text-muted" id="kpiVelocidadDetalle">
                        Sin descargas activas · Timeout: <strong>{{ $config['timeout'] }}s</strong>
                    </div>
                    <div class="text-xs mt-1">
                        X-Accel-Redirect:
                        @if($config['xaccel'])
                            <span class="badge badge-success">Activo</span>
                        @else
                            <span class="badge badge-secondary">Inactivo (PHP)</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 mb-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-xs font-weight-bold text-uppercase text-muted">Cola Pre-Turno</span>
                        <i class="fa-solid fa-layer-group text-success"></i>
                    </div>
                    <div class="h5 font-weight-bold mb-1">
                        <span id="kpiProximosListos">-</span> / <span id="kpiProximosTotal">-</span>
                        <small class="text-muted font-weight-normal">listos en caché</small>
                    </div>
                    <div class="text-xs text-muted">
                        Faltan por bajar: <strong id="kpiProximosPendientes">-</strong> · Buffer: <strong>{{ $config['prefetch_buf'] }}</strong>
                    </div>
                    <div class="text-xs text-muted mt-1">
                        Orden: <code>reciente_sin_datos_al_final</code>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 mb-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-xs font-weight-bold text-uppercase text-muted">Puente Stellum</span>
                        <i class="fa-solid fa-plug text-primary"></i>
                    </div>
                    <div class="h6 font-weight-bold mb-1" id="kpiStellumEstado">
                        <span class="badge badge-secondary">Consultando...</span>
                    </div>
                    <div class="text-xs text-muted text-truncate" title="{{ $config['bridge_url'] }}">
                        {{ $config['bridge_url'] ?: 'STELLUM_BRIDGE_URL no configurada' }}
                    </div>
                    <div class="text-xs text-muted mt-1 text-truncate" title="{{ $stats['dir'] }}">
                        Dir: <code>{{ $stats['dir'] }}</code>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Panel de Descargas Activas en Tiempo Real (visible solo cuando hay flujos activos vía Reverb) -->
    <div id="panelDescargasEnVivo" class="card border-0 shadow-sm mb-3 d-none" style="border-left: 4px solid #034d6d !important;">
        <div class="card-body py-2.5">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-xs font-weight-bold text-uppercase text-primary">
                    <i class="fa-solid fa-bolt fa-beat-fade mr-1"></i> Descargas Activas en Tiempo Real
                </span>
                <span id="lblVelocidadTotalVivo" class="badge badge-primary font-monospace">0 KB/s (0.00 Mbps)</span>
            </div>
            <div id="listaDescargasEnVivo" class="d-flex flex-column" style="gap: 8px;"></div>
        </div>
    </div>

    <!-- Barra de Precarga Masiva Secuencial -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap: 12px;">
                <div class="d-flex flex-wrap align-items-center" style="gap: 10px;">
                    <span class="font-weight-bold text-sm text-slate-700">
                        <i class="fa-solid fa-cloud-arrow-down text-primary mr-1"></i> Precarga previa al turno (orden Stellum):
                    </span>
                    <select id="selectLimiteCola" class="form-control form-control-sm" style="width: auto;">
                        <option value="20">Primeros 20 PDFs</option>
                        <option value="60" selected>Primeros 60 PDFs</option>
                        <option value="120">Primeros 120 PDFs</option>
                        <option value="200">Primeros 200 PDFs</option>
                        <option value="300">Primeros 300 PDFs</option>
                        <option value="400">Primeros 400 PDFs</option>
                        <option value="500">Primeros 500 PDFs</option>
                    </select>
                    <button type="button" id="btnPrecargarFaltantes" class="btn btn-primary btn-sm font-weight-bold" style="background-color:#034d6d;border-color:#034d6d;">
                        <i class="fa-solid fa-bolt mr-1"></i> Cachear Faltantes de la Cola
                    </button>
                    <button type="button" id="btnDetenerPrecarga" class="btn btn-danger btn-sm font-weight-bold d-none">
                        <i class="fa-solid fa-stop mr-1"></i> Detener
                    </button>
                </div>
                <div id="estadoPrecargaBatch" class="text-xs font-weight-bold text-muted"></div>
            </div>
            <div id="wrapProgresoBatch" class="progress mt-2 d-none" style="height: 10px;">
                <div id="barraProgresoBatch" class="progress-bar progress-bar-striped progress-bar-animated bg-success" style="width: 0%;"></div>
            </div>
        </div>
    </div>

    <!-- Pestañas: Cola Ordenada vs Archivos en Disco -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center pb-0" style="gap: 10px;">
            <ul class="nav nav-tabs card-header-tabs" id="tabsCachePdfs" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active font-weight-bold text-sm" id="tab-cola-link" data-toggle="tab" href="#tabCola" role="tab">
                        <i class="fa-solid fa-list-ol mr-1 text-primary"></i> Cola Pre-Turno (Orden IndiceArchivosBridgeController)
                        <span class="badge badge-primary ml-1" id="badgeCountCola">0</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link font-weight-bold text-sm" id="tab-disco-link" data-toggle="tab" href="#tabDisco" role="tab">
                        <i class="fa-solid fa-hard-drive mr-1 text-success"></i> Archivos en Disco SSD
                        <span class="badge badge-success ml-1" id="badgeCountDisco">0</span>
                    </a>
                </li>
            </ul>
            <input type="text" id="filtroTablaCache" class="form-control form-control-sm mb-2" style="max-width: 260px;" placeholder="Filtrar por ID, nombre o estado...">
        </div>

        <div class="tab-content">
            <!-- TAB 1: Cola Ordenada -->
            <div class="tab-pane fade show active" id="tabCola" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0 text-sm" id="tablaCola">
                        <thead class="bg-slate-50 text-slate-600 text-xs uppercase">
                            <tr>
                                <th class="px-3">#</th>
                                <th>ID Stellum</th>
                                <th>Nombre del PDF</th>
                                <th>Delegación</th>
                                <th class="text-center">Págs</th>
                                <th class="text-center">Estatus en Disco</th>
                                <th class="text-right">Tamaño</th>
                                <th>Cacheado el</th>
                                <th class="text-right px-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyCola">
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">
                                    <i class="fa-solid fa-spinner fa-spin mr-1"></i> Consultando cola ordenada desde Stellum...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 2: Archivos en Disco -->
            <div class="tab-pane fade" id="tabDisco" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0 text-sm" id="tablaDisco">
                        <thead class="bg-slate-50 text-slate-600 text-xs uppercase">
                            <tr>
                                <th class="px-3">ID</th>
                                <th>Archivo en Disco</th>
                                <th>Nombre Registrado</th>
                                <th class="text-center">Integridad</th>
                                <th class="text-center">Estado Sesión</th>
                                <th class="text-right">Tamaño</th>
                                <th>Última Modificación</th>
                                <th class="text-right px-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyDisco">
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="fa-solid fa-spinner fa-spin mr-1"></i> Leyendo archivos en disco...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('pos-script')
<script>
(() => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    const urlEstado = '{{ route("admin.cache_pdfs.estado") }}';
    const urlRecachearBase = '{{ url("/admin/cache-pdfs/recachear") }}';
    const urlEliminarBase = '{{ url("/admin/cache-pdfs/archivo") }}';
    const urlPurgar = '{{ route("admin.cache_pdfs.purgar") }}';
    const urlLimpiarTodo = '{{ route("admin.cache_pdfs.limpiar_todo") }}';

    let ultimosProximos = [];
    let descargasActivasMap = new Map();
    let ultimaVelocidadTexto = 'Sin descargas activas · Timeout: {{ $config['timeout'] }}s';
    let cancelandoBatch = false;
    let ejecutandoBatch = false;
    let cargandoEstado = false;
    let timerSyncDebounced = null;

    function formatearVelocidad(kbps) {
        const val = Number(kbps || 0);
        if (val >= 1024) {
            return `${(val / 1024).toFixed(2)} MB/s`;
        }
        return `${val.toFixed(1)} KB/s`;
    }

    function renderDescargasEnVivo() {
        const panel = document.getElementById('panelDescargasEnVivo');
        const lista = document.getElementById('listaDescargasEnVivo');
        const kpiVel = document.getElementById('kpiVelocidadActual');
        const kpiDet = document.getElementById('kpiVelocidadDetalle');
        const lblTot = document.getElementById('lblVelocidadTotalVivo');

        let totalKbps = 0;
        let totalMbps = 0;
        const activas = Array.from(descargasActivasMap.values());
        activas.forEach(d => {
            totalKbps += Number(d.velocidad_kbps || 0);
            totalMbps += Number(d.velocidad_mbps || 0);
        });

        if (kpiVel) {
            kpiVel.textContent = activas.length > 0 ? formatearVelocidad(totalKbps) : '0 KB/s';
            kpiVel.className = activas.length > 0
                ? 'badge badge-primary font-monospace'
                : 'badge badge-light border text-muted font-monospace';
        }
        if (kpiDet) {
            kpiDet.innerHTML = activas.length > 0
                ? `<strong class="text-primary">${totalMbps.toFixed(2)} Mbps</strong> (${activas.length} descarga${activas.length > 1 ? 's' : ''} en curso)`
                : ultimaVelocidadTexto;
        }
        if (lblTot) {
            lblTot.textContent = `${formatearVelocidad(totalKbps)} (${totalMbps.toFixed(2)} Mbps)`;
        }

        if (!panel || !lista) return;
        if (activas.length === 0) {
            panel.classList.add('d-none');
            lista.innerHTML = '';
            return;
        }

        panel.classList.remove('d-none');
        lista.innerHTML = activas.map(d => {
            const pct = d.porcentaje !== null && d.porcentaje !== undefined ? d.porcentaje : null;
            const barraPct = pct !== null ? pct : 100;
            const mbTxt = d.mb_totales ? `${d.mb_recibidos} / ${d.mb_totales} MB` : `${d.mb_recibidos || 0} MB`;
            const pctTxt = pct !== null ? `${pct}%` : 'Transmitiendo...';
            const velTxt = `${formatearVelocidad(d.velocidad_kbps)} (${Number(d.velocidad_mbps || 0).toFixed(2)} Mbps)`;
            return `
                <div>
                    <div class="d-flex justify-content-between align-items-center text-xs mb-1">
                        <span class="font-monospace font-weight-bold text-dark">
                            <i class="fa-solid fa-file-pdf text-danger mr-1"></i>PDF #${d.id}
                            <span class="text-muted font-weight-normal ml-1">${escapeHtml(d.nombre || '')}</span>
                        </span>
                        <span class="font-monospace">
                            <strong class="text-primary">${velTxt}</strong>
                            <span class="text-muted ml-2">${mbTxt} (${pctTxt})</span>
                        </span>
                    </div>
                    <div class="progress" style="height: 7px;">
                        <div class="progress-bar progress-bar-striped progress-bar-animated bg-primary" style="width: ${barraPct}%;"></div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function actualizarFilaEstadoEnVivo(pdfId) {
        const tr = document.querySelector(`#tablaCola tbody tr[data-pdf-id="${pdfId}"]`);
        if (!tr) return;
        const td = tr.querySelector('.col-estado-disco');
        if (!td) return;

        const item = ultimosProximos.find(x => parseInt(x.id, 10) === pdfId);
        const prog = descargasActivasMap.get(pdfId);
        let html = '';

        if (prog) {
            const pctTxt = prog.porcentaje !== null && prog.porcentaje !== undefined ? ` ${prog.porcentaje}%` : '';
            const velTxt = prog.velocidad_kbps > 0 ? ` · ${formatearVelocidad(prog.velocidad_kbps)}` : '';
            html = `<span class="badge badge-primary"><i class="fa-solid fa-spinner fa-spin mr-1"></i>Bajando${pctTxt}${velTxt}</span>`;
        } else if (item && item.en_cache) {
            html = '<span class="badge badge-success"><i class="fa-solid fa-check mr-1"></i>En disco</span>';
        } else {
            html = '<span class="badge badge-warning text-dark"><i class="fa-solid fa-clock mr-1"></i>Pendiente</span>';
        }

        if (item && item.en_captura) {
            html += ' <span class="badge badge-info ml-1">En captura</span>';
        }
        td.innerHTML = html;
    }

    function mostrarAlerta(tipo, mensaje) {
        const el = document.getElementById('alertaCache');
        if (!el) return;
        el.className = `alert alert-${tipo} mb-3`;
        el.innerHTML = mensaje;
        el.classList.remove('d-none');
    }

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, m => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));
    }

    function actualizarKpisRapidos(stats, semaforo) {
        if (stats) {
            document.getElementById('kpiTotalMb').textContent = stats.total_mb;
            document.getElementById('kpiCountDisco').textContent = stats.count;
            document.getElementById('badgeCountDisco').textContent = stats.count;
            const barra = document.getElementById('barraUsoDisco');
            if (barra && stats.porcentaje !== undefined) {
                barra.style.width = `${stats.porcentaje}%`;
                barra.className = `progress-bar ${stats.porcentaje > 85 ? 'bg-danger' : (stats.porcentaje > 60 ? 'bg-warning' : 'bg-info')}`;
            }
        }
        if (semaforo) {
            document.getElementById('kpiSlotsOcupados').textContent = semaforo.ocupados;
            document.getElementById('kpiSlotsMax').textContent = semaforo.max_slots;
        }
        const lblUlt = document.getElementById('lblUltimaAct');
        if (lblUlt) {
            lblUlt.textContent = new Date().toLocaleTimeString('es-MX', { hour12: false });
        }
    }

    function actualizarResumenColaDesdeMemoria() {
        const total = ultimosProximos.length;
        const enCache = ultimosProximos.filter(it => !!it.en_cache).length;
        document.getElementById('kpiProximosListos').textContent = enCache;
        document.getElementById('kpiProximosTotal').textContent = total;
        document.getElementById('kpiProximosPendientes').textContent = Math.max(0, total - enCache);
        document.getElementById('badgeCountCola').textContent = total;
    }

    function programarSyncTabla(ms = 1200) {
        if (timerSyncDebounced) clearTimeout(timerSyncDebounced);
        timerSyncDebounced = setTimeout(() => {
            timerSyncDebounced = null;
            cargarEstado(true);
        }, ms);
    }

    function actualizarBadgeWs(conectado, texto) {
        const el = document.getElementById('badgeWsCache');
        if (!el) return;
        if (conectado) {
            el.className = 'badge badge-success px-2 py-2 d-inline-flex align-items-center';
            el.innerHTML = `<i class="fa-solid fa-circle fa-beat-fade" style="font-size: 8px;"></i><span>${escapeHtml(texto || 'Reverb en vivo')}</span>`;
        } else {
            el.className = 'badge badge-warning text-dark px-2 py-2 d-inline-flex align-items-center';
            el.innerHTML = `<i class="fa-solid fa-plug-circle-xmark"></i><span>${escapeHtml(texto || 'WebSocket desconectado')}</span>`;
        }
    }

    function suscribirWebSockets() {
        if (typeof window.Echo === 'undefined' || !window.Echo) {
            actualizarBadgeWs(false, 'Reverb inactivo');
            return;
        }

        try {
            const conn = window.Echo.connector?.pusher?.connection;
            if (conn) {
                if (conn.state === 'connected') {
                    actualizarBadgeWs(true, 'Reverb en vivo');
                }
                conn.bind('connected', () => actualizarBadgeWs(true, 'Reverb en vivo'));
                conn.bind('disconnected', () => actualizarBadgeWs(false, 'Reconectando...'));
                conn.bind('unavailable', () => actualizarBadgeWs(false, 'Reverb no disponible'));
            } else {
                actualizarBadgeWs(true, 'Reverb en vivo');
            }

            // 1. Eventos directos de caché SSD (descargando / progreso / descargado / error / eliminado / purgado / limpiado)
            window.Echo.channel('monitoreo-cache-pdfs')
                .listen('.cache.actualizado', (e) => {
                    const accion = e.accion || '';
                    const datos = e.datos || {};
                    const pdfId = parseInt(datos.id || 0, 10);

                    actualizarKpisRapidos(datos.stats, datos.semaforo);

                    if (accion === 'descargando' && pdfId > 0) {
                        const item = ultimosProximos.find(x => parseInt(x.id, 10) === pdfId);
                        descargasActivasMap.set(pdfId, {
                            id: pdfId,
                            nombre: item ? item.nombre : '',
                            mb_recibidos: 0,
                            mb_totales: null,
                            porcentaje: null,
                            velocidad_kbps: 0,
                            velocidad_mbps: 0,
                            updatedAt: Date.now(),
                        });
                        renderDescargasEnVivo();
                        actualizarFilaEstadoEnVivo(pdfId);
                    } else if (accion === 'progreso' && pdfId > 0) {
                        const item = ultimosProximos.find(x => parseInt(x.id, 10) === pdfId);
                        descargasActivasMap.set(pdfId, {
                            id: pdfId,
                            nombre: item ? item.nombre : '',
                            mb_recibidos: datos.mb_recibidos ?? 0,
                            mb_totales: datos.mb_totales ?? null,
                            porcentaje: datos.porcentaje ?? null,
                            velocidad_kbps: datos.velocidad_kbps ?? 0,
                            velocidad_mbps: datos.velocidad_mbps ?? 0,
                            updatedAt: Date.now(),
                        });
                        renderDescargasEnVivo();
                        actualizarFilaEstadoEnVivo(pdfId);
                    } else if (accion === 'descargado' && pdfId > 0) {
                        descargasActivasMap.delete(pdfId);
                        if (datos.velocidad_kbps) {
                            ultimaVelocidadTexto = `Última (#${pdfId}): <strong>${formatearVelocidad(datos.velocidad_kbps)}</strong> (${Number(datos.velocidad_mbps || 0).toFixed(2)} Mbps · ${datos.duracion_seg || 0}s)`;
                        }
                        renderDescargasEnVivo();
                        const item = ultimosProximos.find(x => parseInt(x.id, 10) === pdfId);
                        if (item) {
                            item.en_cache = true;
                            item.bytes = datos.bytes || item.bytes;
                            item.mb = datos.mb ?? item.mb;
                            item.mtime = datos.mtime || e.timestamp || item.mtime;
                            actualizarResumenColaDesdeMemoria();
                            renderTablaCola(ultimosProximos);
                            aplicarFiltroTablas();
                        }
                        programarSyncTabla(1500);
                    } else if (accion === 'error' && pdfId > 0) {
                        descargasActivasMap.delete(pdfId);
                        renderDescargasEnVivo();
                        actualizarFilaEstadoEnVivo(pdfId);
                    } else if (accion === 'eliminado' && pdfId > 0) {
                        descargasActivasMap.delete(pdfId);
                        renderDescargasEnVivo();
                        const item = ultimosProximos.find(x => parseInt(x.id, 10) === pdfId);
                        if (item) {
                            item.en_cache = false;
                            item.bytes = 0;
                            item.mb = 0;
                            item.mtime = null;
                            actualizarResumenColaDesdeMemoria();
                            renderTablaCola(ultimosProximos);
                            aplicarFiltroTablas();
                        }
                        programarSyncTabla(1000);
                    } else if (accion === 'purgado' || accion === 'limpiado') {
                        programarSyncTabla(500);
                    }
                });

            // 2. Cuando un capturista toma o libera un PDF, sincronizar badges "En captura" y cola
            window.Echo.channel('monitoreo-lotes')
                .listen('.lote.actualizado', () => {
                    programarSyncTabla(1500);
                });
        } catch (err) {
            console.warn('No se pudo suscribir a Laravel Echo en Caché PDFs:', err);
            actualizarBadgeWs(false, 'Error WebSocket');
        }
    }

    async function cargarEstado(silencioso = false) {
        if (cargandoEstado) return;
        cargandoEstado = true;

        const limite = document.getElementById('selectLimiteCola')?.value || 60;
        const btnRef = document.getElementById('btnRefrescarEstado');
        if (btnRef && !silencioso) btnRef.disabled = true;

        try {
            const resp = await fetch(`${urlEstado}?limite=${encodeURIComponent(limite)}&_t=${Date.now()}`, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store'
            });
            const data = await resp.json();
            if (!data.ok) throw new Error(data.mensaje || 'No se pudo obtener el estado del caché.');

            actualizarKpisRapidos(data.stats, data.semaforo);

            // KPIs cola
            document.getElementById('kpiProximosListos').textContent = data.resumen_proximos.en_cache;
            document.getElementById('kpiProximosTotal').textContent = data.resumen_proximos.total;
            document.getElementById('kpiProximosPendientes').textContent = data.resumen_proximos.pendientes;
            document.getElementById('badgeCountCola').textContent = data.resumen_proximos.total;
            document.getElementById('badgeCountDisco').textContent = data.en_disco.length;

            // KPI Stellum
            const stEl = document.getElementById('kpiStellumEstado');
            if (data.stellum_ok) {
                stEl.innerHTML = '<span class="badge badge-success"><i class="fa-solid fa-check mr-1"></i> Conectado</span>';
            } else {
                stEl.innerHTML = `<span class="badge badge-danger" title="${escapeHtml(data.stellum_error)}"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Sin respuesta</span>`;
            }

            ultimosProximos = data.proximos || [];
            renderTablaCola(ultimosProximos);
            renderTablaDisco(data.en_disco || []);
            aplicarFiltroTablas();
        } catch (err) {
            if (!silencioso) {
                mostrarAlerta('danger', `<i class="fa-solid fa-circle-exclamation mr-1"></i> Error al consultar estado: ${escapeHtml(err.message)}`);
            }
        } finally {
            cargandoEstado = false;
            if (btnRef) btnRef.disabled = false;
        }
    }

    function renderTablaCola(items) {
        const tbody = document.getElementById('tbodyCola');
        if (!tbody) return;
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">No hay PDFs pendientes en la cola (o Stellum no devolvió registros).</td></tr>';
            return;
        }

        tbody.innerHTML = items.map(it => {
            const prog = descargasActivasMap.get(parseInt(it.id, 10));
            let badgeEstado = prog
                ? `<span class="badge badge-primary"><i class="fa-solid fa-spinner fa-spin mr-1"></i>Bajando${prog.porcentaje !== null && prog.porcentaje !== undefined ? ' ' + prog.porcentaje + '%' : ''}${prog.velocidad_kbps > 0 ? ' · ' + formatearVelocidad(prog.velocidad_kbps) : ''}</span>`
                : (it.en_cache
                    ? '<span class="badge badge-success"><i class="fa-solid fa-check mr-1"></i>En disco</span>'
                    : '<span class="badge badge-warning text-dark"><i class="fa-solid fa-clock mr-1"></i>Pendiente</span>');
            if (it.en_captura) {
                badgeEstado += ' <span class="badge badge-info ml-1">En captura</span>';
            }

            const btnRecache = it.en_cache
                ? `<button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 mr-1" onclick="window.cachePdfsAccion.recachear(${it.id}, true)" title="Volver a descargar desde Stellum"><i class="fa-solid fa-rotate"></i> Re-cachear</button>`
                : `<button type="button" class="btn btn-xs btn-primary py-0 px-2 mr-1" onclick="window.cachePdfsAccion.recachear(${it.id}, false)" title="Descargar al disco SSD ahora"><i class="fa-solid fa-download"></i> Cachear</button>`;

            const btnDel = it.en_cache
                ? `<button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" onclick="window.cachePdfsAccion.eliminar(${it.id})" title="Eliminar del disco SSD"><i class="fa-solid fa-trash"></i></button>`
                : '';

            return `
                <tr data-pdf-id="${it.id}">
                    <td class="px-3 font-weight-bold text-muted">${it.posicion}</td>
                    <td class="font-monospace font-weight-bold">#${it.id}</td>
                    <td class="font-monospace text-xs">${escapeHtml(it.nombre)}</td>
                    <td class="text-xs">${escapeHtml(it.delegacion || '—')}</td>
                    <td class="text-center">${it.paginas || '—'}</td>
                    <td class="text-center col-estado-disco">${badgeEstado}</td>
                    <td class="text-right font-monospace text-xs">${it.en_cache ? (it.mb + ' MB') : '—'}</td>
                    <td class="text-xs text-muted">${escapeHtml(it.mtime || '—')}</td>
                    <td class="text-right px-3 text-nowrap">${btnRecache}${btnDel}</td>
                </tr>
            `;
        }).join('');
    }

    function renderTablaDisco(items) {
        const tbody = document.getElementById('tbodyDisco');
        if (!tbody) return;
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">El directorio de caché SSD está vacío.</td></tr>';
            return;
        }

        tbody.innerHTML = items.map(it => {
            const badgeVal = it.valido
                ? '<span class="badge badge-success">PDF Válido</span>'
                : '<span class="badge badge-danger">Corrupto</span>';

            let badgeBd = '<span class="badge badge-light border">En caché</span>';
            if (it.estado_bd === 'en_captura') badgeBd = '<span class="badge badge-info">En captura</span>';
            else if (it.estado_bd === 'completado') badgeBd = '<span class="badge badge-secondary">Completado</span>';

            return `
                <tr>
                    <td class="px-3 font-monospace font-weight-bold">#${it.id}</td>
                    <td class="font-monospace text-xs">${escapeHtml(it.archivo)}</td>
                    <td class="font-monospace text-xs">${escapeHtml(it.nombre || '—')}</td>
                    <td class="text-center">${badgeVal}</td>
                    <td class="text-center">${badgeBd}</td>
                    <td class="text-right font-monospace text-xs">${it.mb} MB</td>
                    <td class="text-xs text-muted">${escapeHtml(it.mtime)} <span class="text-muted">(${it.edad_min} min)</span></td>
                    <td class="text-right px-3 text-nowrap">
                        <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 mr-1" onclick="window.cachePdfsAccion.recachear(${it.id}, true)" title="Re-descargar desde Stellum">
                            <i class="fa-solid fa-rotate"></i> Re-cachear
                        </button>
                        <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" onclick="window.cachePdfsAccion.eliminar(${it.id})" title="Eliminar de disco">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    async function recachearUno(id, forzar = true, silencioso = false) {
        try {
            if (!silencioso) {
                mostrarAlerta('info', `<i class="fa-solid fa-spinner fa-spin mr-1"></i> Descargando PDF #${id} desde Stellum...`);
            }
            const resp = await fetch(`${urlRecachearBase}/${id}`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ forzar }),
                credentials: 'same-origin'
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                throw new Error(data.mensaje || `HTTP ${resp.status}`);
            }
            if (!silencioso) {
                mostrarAlerta('success', `<i class="fa-solid fa-check-circle mr-1"></i> ${escapeHtml(data.mensaje)}`);
                await cargarEstado();
            }
            return { ok: true, data };
        } catch (err) {
            if (!silencioso) {
                mostrarAlerta('danger', `<i class="fa-solid fa-triangle-exclamation mr-1"></i> Error en PDF #${id}: ${escapeHtml(err.message)}`);
            }
            return { ok: false, error: err.message };
        }
    }

    async function eliminarUno(id) {
        if (!confirm(`¿Eliminar el PDF #${id} del caché SSD en disco?`)) return;
        try {
            const resp = await fetch(`${urlEliminarBase}/${id}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                throw new Error(data.mensaje || `HTTP ${resp.status}`);
            }
            mostrarAlerta('success', `<i class="fa-solid fa-trash-can mr-1"></i> ${escapeHtml(data.mensaje)}`);
            await cargarEstado();
        } catch (err) {
            mostrarAlerta('warning', `<i class="fa-solid fa-triangle-exclamation mr-1"></i> ${escapeHtml(err.message)}`);
        }
    }

    async function precargarFaltantesCola() {
        if (ejecutandoBatch) return;
        const faltantes = ultimosProximos.filter(it => !it.en_cache);
        if (!faltantes.length) {
            mostrarAlerta('success', '<i class="fa-solid fa-check-double mr-1"></i> Todos los PDFs visibles de la cola ya están cacheados en disco.');
            return;
        }

        ejecutandoBatch = true;
        cancelandoBatch = false;

        const btnStart = document.getElementById('btnPrecargarFaltantes');
        const btnStop = document.getElementById('btnDetenerPrecarga');
        const wrapProg = document.getElementById('wrapProgresoBatch');
        const barraProg = document.getElementById('barraProgresoBatch');
        const lblEstado = document.getElementById('estadoPrecargaBatch');

        btnStart.disabled = true;
        btnStop.classList.remove('d-none');
        wrapProg.classList.remove('d-none');

        let okCount = 0;
        let errCount = 0;
        const total = faltantes.length;

        for (let i = 0; i < total; i++) {
            if (cancelandoBatch) break;
            const item = faltantes[i];
            const pct = Math.round(((i) / total) * 100);
            barraProg.style.width = `${pct}%`;
            lblEstado.textContent = `Descargando ${i + 1} / ${total}: PDF #${item.id} (${item.nombre})...`;

            const res = await recachearUno(item.id, false, true);
            if (res.ok) okCount++;
            else errCount++;
        }

        barraProg.style.width = '100%';
        lblEstado.textContent = cancelandoBatch
            ? `Detenido: ${okCount} cacheados, ${errCount} con error.`
            : `Completado: ${okCount} cacheados, ${errCount} con error.`;

        mostrarAlerta(errCount > 0 ? 'warning' : 'success',
            `<i class="fa-solid fa-cloud-arrow-down mr-1"></i> Precarga finalizada: <strong>${okCount}</strong> PDF(s) cacheados correctamente${errCount > 0 ? `, <strong>${errCount}</strong> con error` : ''}.`
        );

        ejecutandoBatch = false;
        btnStart.disabled = false;
        btnStop.classList.add('d-none');
        await cargarEstado();
    }

    function aplicarFiltroTablas() {
        const q = (document.getElementById('filtroTablaCache')?.value || '').toLowerCase().trim();
        document.querySelectorAll('#tablaCola tbody tr, #tablaDisco tbody tr').forEach(tr => {
            tr.style.display = (!q || tr.innerText.toLowerCase().includes(q)) ? '' : 'none';
        });
    }

    window.cachePdfsAccion = {
        recachear: recachearUno,
        eliminar: eliminarUno
    };

    document.getElementById('selectLimiteCola')?.addEventListener('change', () => cargarEstado(false));
    document.getElementById('filtroTablaCache')?.addEventListener('input', aplicarFiltroTablas);
    document.getElementById('btnPrecargarFaltantes')?.addEventListener('click', precargarFaltantesCola);
    document.getElementById('btnDetenerPrecarga')?.addEventListener('click', () => { cancelandoBatch = true; });

    document.getElementById('btnPurgarExcedentes')?.addEventListener('click', async () => {
        try {
            const resp = await fetch(urlPurgar, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const data = await resp.json();
            mostrarAlerta('success', `<i class="fa-solid fa-broom mr-1"></i> ${escapeHtml(data.mensaje)}`);
            await cargarEstado();
        } catch (err) {
            mostrarAlerta('danger', `Error al purgar: ${escapeHtml(err.message)}`);
        }
    });

    document.getElementById('btnLimpiarTodo')?.addEventListener('click', async () => {
        if (!confirm('¿Eliminar TODOS los PDFs en caché SSD que no estén en captura activa?')) return;
        try {
            const resp = await fetch(urlLimpiarTodo, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const data = await resp.json();
            mostrarAlerta('success', `<i class="fa-solid fa-trash-can mr-1"></i> ${escapeHtml(data.mensaje)}`);
            await cargarEstado();
        } catch (err) {
            mostrarAlerta('danger', `Error al limpiar caché: ${escapeHtml(err.message)}`);
        }
    });

    // Limpiar en memoria (sin peticiones HTTP) cualquier barra sin eventos Reverb en > 15s
    setInterval(() => {
        if (descargasActivasMap.size === 0) return;
        const ahora = Date.now();
        let huboCambios = false;
        const expirados = [];
        descargasActivasMap.forEach((val, id) => {
            if (ahora - (val.updatedAt || 0) > 15000) {
                expirados.push(id);
                huboCambios = true;
            }
        });
        if (huboCambios) {
            expirados.forEach(id => {
                descargasActivasMap.delete(id);
                actualizarFilaEstadoEnVivo(id);
            });
            renderDescargasEnVivo();
        }
    }, 5000);

    cargarEstado(false);
    // Esperar al DOMContentLoaded (donde layouts/app.blade.php inicializa window.Echo)
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(suscribirWebSockets, 150));
    } else {
        setTimeout(suscribirWebSockets, 150);
    }
})();
</script>
@endsection
