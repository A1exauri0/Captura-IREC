@extends('layouts.crud')

@section('titulo', 'Control de Caché de PDFs (SSD)')
@section('crud_modulo', 'Administración del Servidor')
@section('crud_titulo', 'Caché SSD de PDFs y Precarga de Turno')
@section('crud_subtitulo', 'Monitorea el estado en disco, la cola ordenada según IndiceArchivosBridgeController, re-cachea archivos o limpia espacio.')

@section('crud_acciones')
    <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
        <button type="button" id="btnToggleAutoRefresh" class="btn btn-success btn-sm font-weight-bold" title="Activar o pausar actualización automática cada 5 segundos">
            <i class="fa-solid fa-circle fa-beat-fade mr-1" style="font-size: 8px;"></i>
            <span id="lblAutoRefresh">En vivo (5s)</span>
        </button>
        <span id="lblUltimaAct" class="text-xs text-muted font-monospace mr-1">—</span>
        <button type="button" id="btnRefrescarEstado" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-rotate mr-1"></i> Actualizar
        </button>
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
                        <span class="text-xs font-weight-bold text-uppercase text-muted">Semáforo Descargas</span>
                        <i class="fa-solid fa-traffic-light text-warning"></i>
                    </div>
                    <div class="h5 font-weight-bold mb-1">
                        <span id="kpiSlotsOcupados">{{ $semaforo['ocupados'] }}</span> / <span id="kpiSlotsMax">{{ $semaforo['max_slots'] }}</span>
                        <small class="text-muted font-weight-normal">activas</small>
                    </div>
                    <div class="text-xs text-muted">
                        Timeout: <strong>{{ $config['timeout'] }}s</strong> · Min: <strong>{{ $config['low_speed_kb'] }} KB/s</strong> ({{ $config['low_speed_time'] }}s)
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
    let cancelandoBatch = false;
    let ejecutandoBatch = false;
    let cargandoEstado = false;
    let autoRefreshActivo = true;
    let timerAutoRefresh = null;
    const INTERVALO_REFRESH_MS = 5000;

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

            // KPIs disco
            document.getElementById('kpiTotalMb').textContent = data.stats.total_mb;
            document.getElementById('kpiCountDisco').textContent = data.stats.count;
            const barra = document.getElementById('barraUsoDisco');
            if (barra) {
                barra.style.width = `${data.stats.porcentaje}%`;
                barra.className = `progress-bar ${data.stats.porcentaje > 85 ? 'bg-danger' : (data.stats.porcentaje > 60 ? 'bg-warning' : 'bg-info')}`;
            }

            // KPIs semáforo
            document.getElementById('kpiSlotsOcupados').textContent = data.semaforo.ocupados;
            document.getElementById('kpiSlotsMax').textContent = data.semaforo.max_slots;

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

            const lblUlt = document.getElementById('lblUltimaAct');
            if (lblUlt) {
                lblUlt.textContent = new Date().toLocaleTimeString('es-MX', { hour12: false });
            }
        } catch (err) {
            if (!silencioso) {
                mostrarAlerta('danger', `<i class="fa-solid fa-circle-exclamation mr-1"></i> Error al consultar estado: ${escapeHtml(err.message)}`);
            }
        } finally {
            cargandoEstado = false;
            if (btnRef) btnRef.disabled = false;
        }
    }

    function iniciarAutoRefresh() {
        if (timerAutoRefresh) clearInterval(timerAutoRefresh);
        timerAutoRefresh = setInterval(() => {
            if (!autoRefreshActivo || document.hidden) return;
            cargarEstado(true);
        }, INTERVALO_REFRESH_MS);
    }

    function actualizarBotonAutoRefresh() {
        const btn = document.getElementById('btnToggleAutoRefresh');
        const lbl = document.getElementById('lblAutoRefresh');
        if (!btn || !lbl) return;
        if (autoRefreshActivo) {
            btn.className = 'btn btn-success btn-sm font-weight-bold';
            btn.innerHTML = '<i class="fa-solid fa-circle fa-beat-fade mr-1" style="font-size: 8px;"></i><span id="lblAutoRefresh">En vivo (5s)</span>';
        } else {
            btn.className = 'btn btn-outline-secondary btn-sm font-weight-bold';
            btn.innerHTML = '<i class="fa-solid fa-pause mr-1"></i><span id="lblAutoRefresh">Pausado</span>';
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
            let badgeEstado = it.en_cache
                ? '<span class="badge badge-success"><i class="fa-solid fa-check mr-1"></i>En disco</span>'
                : '<span class="badge badge-warning text-dark"><i class="fa-solid fa-clock mr-1"></i>Pendiente</span>';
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
                    <td class="text-center">${badgeEstado}</td>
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

    document.getElementById('btnRefrescarEstado')?.addEventListener('click', () => cargarEstado(false));
    document.getElementById('btnToggleAutoRefresh')?.addEventListener('click', () => {
        autoRefreshActivo = !autoRefreshActivo;
        actualizarBotonAutoRefresh();
        if (autoRefreshActivo) cargarEstado(true);
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && autoRefreshActivo) cargarEstado(true);
    });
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

    cargarEstado(false);
    iniciarAutoRefresh();
})();
</script>
@endsection
