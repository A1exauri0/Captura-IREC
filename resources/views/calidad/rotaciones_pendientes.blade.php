@extends('layouts.crud')

@section('titulo', 'Rotaciones de Páginas (Calidad)')
@section('crud_modulo', 'Muestreo y Calidad')
@section('crud_titulo', 'Rotaciones Físicas de Páginas')
@section('crud_subtitulo', 'Revisa las páginas marcadas por los capturistas, aplica la rotación física una sola vez y reemplaza automáticamente todos los PDFs que comparten el mismo hash guardando hash anterior y nuevo.')

@section('contenido')
    <!-- Pestañas por estado -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 8px;">
        <div class="d-flex flex-wrap" style="gap: 8px;">
            @foreach([
                'pendiente'  => ['label' => 'Pendientes',  'badge' => 'badge-warning'],
                'aplicada'   => ['label' => 'Aplicadas',   'badge' => 'badge-success'],
                'descartada' => ['label' => 'Descartadas', 'badge' => 'badge-secondary'],
                'todos'      => ['label' => 'Todas',       'badge' => 'badge-info'],
            ] as $k => $meta)
                <a href="{{ route('admin.rotaciones.index', array_filter(['estado' => $k, 'delegacion_id' => $delegacionId, 'q' => $q])) }}"
                   class="btn btn-sm {{ $estado === $k ? 'btn-primary' : 'btn-light border' }}"
                   style="{{ $estado === $k ? 'background-color:#034d6d;border-color:#034d6d;' : '' }}">
                    {{ $meta['label'] }}
                    @if($k !== 'todos')
                        <span class="badge {{ $meta['badge'] }} ml-1">{{ $contadores[$k] ?? 0 }}</span>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="d-flex align-items-center" style="gap: 8px;">
            <button type="button" id="btnVpnCalidad" class="btn btn-sm btn-outline-primary font-weight-bold" title="Conectar carpeta directa VPN para cargar y rotar PDFs al instante">
                <i class="fa-solid fa-network-wired mr-1"></i> <span id="lblVpnCalidad">VPN Directo</span>
            </button>
            <input type="file" id="inputVpnCalidadFallback" webkitdirectory directory multiple class="d-none">
        </div>
    </div>

    <!-- Filtros -->
    <form method="GET" action="{{ route('admin.rotaciones.index') }}" class="card border-0 shadow-sm mb-3">
        <input type="hidden" name="estado" value="{{ $estado }}">
        <div class="card-body py-2.5 d-flex flex-wrap align-items-end" style="gap: 10px;">
            <div>
                <label class="text-xs font-weight-bold mb-1 d-block">Delegación</label>
                <select name="delegacion_id" class="form-control form-control-sm">
                    <option value="">Todas</option>
                    @foreach($delegaciones as $del)
                        <option value="{{ $del->id }}" {{ (string)$delegacionId === (string)$del->id ? 'selected' : '' }}>
                            {{ str_pad($del->clave ?? $del->id, 2, '0', STR_PAD_LEFT) }} — {{ $del->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div style="min-width: 260px;">
                <label class="text-xs font-weight-bold mb-1 d-block">Buscar archivo o hash</label>
                <input type="text" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="Nombre del PDF o hash...">
            </div>
            <div>
                <button type="submit" class="btn btn-sm btn-primary" style="background-color:#034d6d;border-color:#034d6d;">
                    <i class="fa-solid fa-magnifying-glass mr-1"></i> Filtrar
                </button>
                <a href="{{ route('admin.rotaciones.index', ['estado' => $estado]) }}" class="btn btn-sm btn-light border">Limpiar</a>
            </div>
        </div>
    </form>

    <!-- Tabla de solicitudes -->
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="thead-light">
                    <tr>
                        <th style="width:60px;">#</th>
                        <th>Delegación</th>
                        <th>Archivo y Grupo de Hash</th>
                        <th>Página / Giro</th>
                        <th>Reportado por</th>
                        <th>Hashes (Anterior → Nuevo)</th>
                        <th>Estado</th>
                        <th class="text-right" style="width: 190px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($solicitudes as $sol)
                        @php
                            $dirTxt = $sol->grados === -90 ? '-90° Izq.' : ($sol->grados === 180 ? '180° Inv.' : '+90° Der.');
                            $pagsHash = ($sol->hash_anterior && isset($pendientesPorHash[$sol->hash_anterior]))
                                ? $pendientesPorHash[$sol->hash_anterior]
                                : [['id' => $sol->id, 'pagina' => (int)$sol->pagina, 'grados' => (int)$sol->grados]];
                            $grupoLista = is_array($sol->archivos_grupo) ? $sol->archivos_grupo : [];
                            $audPrincipal = ($sol->indice_pdf_id && isset($audPorId[(int)$sol->indice_pdf_id]))
                                ? $audPorId[(int)$sol->indice_pdf_id]
                                : (($sol->hash_anterior && !empty($audPorHash[$sol->hash_anterior])) ? $audPorHash[$sol->hash_anterior][0] : null);
                            $nombreMostrado = ($audPrincipal && !empty($audPrincipal->archivo_nuevo))
                                ? $audPrincipal->archivo_nuevo
                                : $sol->archivo_original;
                            $solPayload = [
                                'id'               => $sol->id,
                                'archivo_original' => $nombreMostrado,
                                'ruta_origen'      => $sol->ruta_origen,
                                'pagina'           => (int) $sol->pagina,
                                'grados'           => (int) $sol->grados,
                                'total_paginas'    => (int) $sol->total_paginas,
                                'total_pdfs_grupo' => (int) $sol->total_pdfs_grupo,
                                'hash_anterior'    => $sol->hash_anterior,
                                'pags_hash'        => $pagsHash,
                                'url_ver_pdf'      => route('admin.rotaciones.ver_pdf', $sol->id),
                                'url_aplicar'      => route('admin.rotaciones.aplicar', $sol->id),
                                'url_descartar'    => route('admin.rotaciones.descartar', $sol->id),
                            ];
                        @endphp
                        <tr>
                            <td class="font-weight-bold text-muted">#{{ $sol->id }}</td>
                            <td class="text-nowrap">{{ $sol->delegacion?->nombre ?? '—' }}</td>
                            <td>
                                <div class="font-weight-bold font-monospace text-dark" style="font-size: 12px;">
                                    {{ $nombreMostrado }}
                                    @if($audPrincipal && !empty($audPrincipal->archivo_nuevo))
                                        <span class="badge badge-success ml-1" style="font-size: 10px;">Capturado</span>
                                    @endif
                                </div>
                                @if($nombreMostrado !== $sol->archivo_original)
                                    <div class="text-xs text-muted font-monospace">Original: {{ $sol->archivo_original }}</div>
                                @endif
                                @if($sol->total_pdfs_grupo > 1)
                                    <span class="badge badge-info mt-1" title="Todos los PDFs con el mismo hash se reemplazarán con el archivo rotado">
                                        <i class="fa-solid fa-layer-group mr-1"></i>{{ $sol->total_pdfs_grupo }} PDFs con mismo hash
                                    </span>
                                    @if(count($grupoLista) > 1)
                                        <details class="mt-1">
                                            <summary class="text-xs text-primary" style="cursor:pointer;">Ver los {{ count($grupoLista) }} archivos del grupo</summary>
                                            <ul class="mb-0 pl-3 text-xs font-monospace text-muted">
                                                @foreach($grupoLista as $gItem)
                                                    @php
                                                        $gId = !empty($gItem['indice_pdf_id']) ? (int)$gItem['indice_pdf_id'] : null;
                                                        $gAud = ($gId && isset($audPorId[$gId])) ? $audPorId[$gId] : null;
                                                        $gNom = ($gAud && !empty($gAud->archivo_nuevo)) ? $gAud->archivo_nuevo : ($gItem['nombre'] ?? '');
                                                    @endphp
                                                    <li>
                                                        {{ $gNom }}
                                                        @if($gAud && !empty($gAud->archivo_nuevo))
                                                            <span class="text-success font-weight-bold">✓</span>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <span class="badge badge-warning font-weight-bold">Pág. {{ $sol->pagina }} / {{ $sol->total_paginas }}</span>
                                <span class="badge badge-dark">{{ $dirTxt }}</span>
                                @if($sol->estado === 'pendiente' && count($pagsHash) > 1)
                                    <div class="text-xs text-info mt-1 font-weight-bold">
                                        +{{ count($pagsHash) - 1 }} pág. más en el mismo PDF
                                    </div>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <div class="text-xs font-weight-bold">{{ $sol->solicitante?->name ?? 'Sistema' }}</div>
                                <div class="text-xs text-muted">{{ $sol->created_at?->format('d/m/Y H:i') }}</div>
                            </td>
                            <td class="font-monospace" style="font-size: 11px; max-width: 230px;">
                                @if($sol->hash_anterior)
                                    <div class="text-truncate text-muted" title="Hash anterior: {{ $sol->hash_anterior }}">
                                        <strong>Ant:</strong> {{ substr($sol->hash_anterior, 0, 14) }}…
                                    </div>
                                @endif
                                @if($sol->hash_nuevo)
                                    <div class="text-truncate text-success" title="Hash nuevo: {{ $sol->hash_nuevo }}">
                                        <strong>Nvo:</strong> {{ substr($sol->hash_nuevo, 0, 14) }}…
                                    </div>
                                @endif
                                @if($sol->procesador)
                                    <div class="text-xs text-muted mt-0.5">Por: {{ $sol->procesador->name }}</div>
                                @endif
                            </td>
                            <td>
                                @if($sol->estado === 'pendiente')
                                    <span class="badge badge-warning">Pendiente</span>
                                @elseif($sol->estado === 'aplicada')
                                    <span class="badge badge-success">Aplicada ✓</span>
                                @else
                                    <span class="badge badge-secondary">Descartada</span>
                                @endif
                            </td>
                            <td class="text-right text-nowrap">
                                @if($sol->estado === 'pendiente')
                                    <button type="button"
                                        class="btn btn-sm btn-warning font-weight-bold btn-abrir-revisar-rotacion"
                                        data-sol='@json($solPayload)'>
                                        <i class="fa-solid fa-rotate mr-1"></i> Revisar y Rotar
                                    </button>
                                @else
                                    <a href="{{ route('admin.rotaciones.ver_pdf', $sol->id) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Ver PDF actual">
                                        <i class="fa-regular fa-file-pdf"></i> Ver PDF
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">
                                No hay solicitudes de rotación en esta vista.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($solicitudes->hasPages())
            <div class="card-footer bg-white">
                {{ $solicitudes->links() }}
            </div>
        @endif
    </div>

    <!-- Modal de Revisión y Rotación Física para Calidad -->
    <div class="modal fade" id="modalRevisarRotacion" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white py-2.5">
                    <div>
                        <h5 class="modal-title font-weight-bold mb-0">
                            <i class="fa-solid fa-rotate text-warning mr-2"></i>Revisar y Aplicar Rotación Física
                        </h5>
                        <small id="lblModalRotArchivo" class="text-light font-monospace"></small>
                    </div>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="modal-body">
                    <div id="bannerGrupoHashCalidad" class="alert alert-info py-2 px-3 small d-none"></div>

                    <div class="row">
                        <!-- Columna izquierda: Configuración de página(s) y giro -->
                        <div class="col-md-4 border-right">
                            <div class="form-group mb-2">
                                <label class="small font-weight-bold">Página a rotar</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" id="inputCalPag" class="form-control font-weight-bold" min="1" value="1">
                                    <div class="input-group-append">
                                        <span class="input-group-text" id="lblCalTotalPags">/ 1</span>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-3">
                                <label class="small font-weight-bold">Dirección del giro</label>
                                <div class="btn-group btn-group-sm d-flex" role="group">
                                    <button type="button" class="btn btn-outline-secondary btn-cal-dir" data-grados="-90">-90° Izq</button>
                                    <button type="button" class="btn btn-warning font-weight-bold btn-cal-dir" data-grados="90">+90° Der</button>
                                    <button type="button" class="btn btn-outline-secondary btn-cal-dir" data-grados="180">180° Inv</button>
                                </div>
                            </div>

                            <div id="boxVariasPagsHash" class="d-none mb-3 p-2 rounded bg-light border small">
                                <div class="font-weight-bold text-primary mb-1">
                                    <i class="fa-solid fa-copy mr-1"></i>Otras páginas pendientes en este PDF:
                                </div>
                                <div id="listaVariasPagsHash" class="mb-2"></div>
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="chkIncluirTodasHash" checked>
                                    <label class="custom-control-label font-weight-bold" for="chkIncluirTodasHash">
                                        Rotar todas las páginas pendientes en una sola pasada
                                    </label>
                                </div>
                            </div>

                            <div class="form-group mb-2">
                                <label class="small font-weight-bold">Observación (opcional)</label>
                                <textarea id="txtObsCalidadRot" rows="2" class="form-control form-control-sm" placeholder="Nota de Calidad..."></textarea>
                            </div>

                            <div id="estadoCargaCalidad" class="small text-muted mt-2"></div>
                        </div>

                        <!-- Columna derecha: Vista previa Antes vs Después con PDF.js -->
                        <div class="col-md-8">
                            <div class="row text-center">
                                <div class="col-6">
                                    <div class="small font-weight-bold text-muted mb-1">ACTUAL</div>
                                    <div class="border rounded bg-light d-flex align-items-center justify-content-center p-2" style="height: 320px;">
                                        <canvas id="canvasCalActual" style="max-width:100%; max-height:100%;"></canvas>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="small font-weight-bold text-warning mb-1">DESPUÉS DE ROTAR</div>
                                    <div class="border border-warning rounded bg-light d-flex align-items-center justify-content-center p-2" style="height: 320px;">
                                        <canvas id="canvasCalPreview" style="max-width:100%; max-height:100%;"></canvas>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 d-flex justify-content-between">
                    <button type="button" id="btnDescartarRotCalidad" class="btn btn-sm btn-outline-danger font-weight-bold">
                        <i class="fa-solid fa-ban mr-1"></i> Descartar solicitud
                    </button>
                    <div>
                        <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="button" id="btnAplicarRotCalidad" class="btn btn-sm btn-success font-weight-bold">
                            <i class="fa-solid fa-check mr-1"></i> Aplicar Rotación Física y Reemplazar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script>
        (function () {
            if (typeof window.pdfjsLib !== 'undefined' && window.pdfjsLib.GlobalWorkerOptions) {
                window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
            }

            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
            let solActual = null;
            let pdfDocCal = null;
            let blobActualCal = null;
            let gradosCal = 90;

            // Soporte VPN Directo (reutiliza IndexedDB si ya se conectó en Estación de Captura)
            let vpnDirHandle = null;
            let vpnArchivosMapa = null;

            async function leerHandleVpnIdb() {
                try {
                    const db = await new Promise((res) => {
                        const r = indexedDB.open('captura_irec_vpn_db', 1);
                        r.onupgradeneeded = () => { if (!r.result.objectStoreNames.contains('handles')) r.result.createObjectStore('handles'); };
                        r.onsuccess = () => res(r.result);
                        r.onerror = () => res(null);
                    });
                    if (!db) return null;
                    const h = await new Promise((res) => {
                        const tx = db.transaction('handles', 'readonly');
                        const g = tx.objectStore('handles').get('vpn_dir_handle');
                        g.onsuccess = () => res(g.result || null);
                        g.onerror = () => res(null);
                    });
                    db.close();
                    return h;
                } catch (_) { return null; }
            }

            async function leerDesdeVpn(rutaOrigen) {
                if ((!vpnDirHandle && !vpnArchivosMapa) || !rutaOrigen) return null;
                const partes = String(rutaOrigen).replace(/\//g, '\\').split('\\').map(s => s.trim()).filter(Boolean);
                if (partes.length < 2) return null;
                if (vpnDirHandle) {
                    const raiz = String(vpnDirHandle.name || '').trim().toLowerCase();
                    const intentos = [];
                    const idx = partes.findIndex(p => p.toLowerCase() === raiz);
                    if (idx !== -1 && idx < partes.length - 1) intentos.push(partes.slice(idx + 1));
                    if (/^\d{1,3}(\.\d{1,3}){3}$/.test(partes[0]) && partes.length > 2) intentos.push(partes.slice(2));
                    for (const segs of intentos) {
                        try {
                            let d = vpnDirHandle;
                            for (let i = 0; i < segs.length - 1; i++) d = await d.getDirectoryHandle(segs[i]);
                            const fh = await d.getFileHandle(segs[segs.length - 1]);
                            const f = await fh.getFile();
                            return new Blob([f], { type: 'application/pdf' });
                        } catch (_) {}
                    }
                }
                if (vpnArchivosMapa) {
                    const nom = partes[partes.length - 1].toLowerCase();
                    const padre = partes[partes.length - 2].toLowerCase();
                    const f = vpnArchivosMapa.get(`${padre}/${nom}`) || vpnArchivosMapa.get(nom);
                    if (f) return new Blob([f], { type: 'application/pdf' });
                }
                return null;
            }

            document.getElementById('btnVpnCalidad')?.addEventListener('click', async () => {
                if (typeof window.showDirectoryPicker === 'function') {
                    try {
                        const saved = await leerHandleVpnIdb();
                        if (saved && (await saved.requestPermission({ mode: 'read' })) === 'granted') {
                            vpnDirHandle = saved;
                        } else {
                            vpnDirHandle = await window.showDirectoryPicker({ mode: 'read' });
                        }
                        document.getElementById('lblVpnCalidad').textContent = 'VPN Directo ✓';
                        document.getElementById('btnVpnCalidad').className = 'btn btn-sm btn-success font-weight-bold';
                        return;
                    } catch (e) { if (e.name === 'AbortError') return; }
                }
                document.getElementById('inputVpnCalidadFallback')?.click();
            });

            document.getElementById('inputVpnCalidadFallback')?.addEventListener('change', (e) => {
                const files = e.target.files;
                if (!files || !files.length) return;
                const mapa = new Map();
                for (let i = 0; i < files.length; i++) {
                    const rel = String(files[i].webkitRelativePath || files[i].name).replace(/\\/g, '/').toLowerCase();
                    const segs = rel.split('/').filter(Boolean);
                    const nom = segs[segs.length - 1];
                    if (nom && nom.endsWith('.pdf')) {
                        mapa.set(nom, files[i]);
                        if (segs.length >= 2) mapa.set(`${segs[segs.length - 2]}/${nom}`, files[i]);
                    }
                }
                vpnArchivosMapa = mapa;
                document.getElementById('lblVpnCalidad').textContent = 'VPN Directo ✓';
                document.getElementById('btnVpnCalidad').className = 'btn btn-sm btn-success font-weight-bold';
            });

            function actualizarBotonesDir() {
                document.querySelectorAll('.btn-cal-dir').forEach(b => {
                    const g = parseInt(b.dataset.grados, 10);
                    b.className = (g === gradosCal)
                        ? 'btn btn-warning font-weight-bold btn-cal-dir'
                        : 'btn btn-outline-secondary btn-cal-dir';
                });
            }

            async function renderPreviewCalidad() {
                const cAct = document.getElementById('canvasCalActual');
                const cPrev = document.getElementById('canvasCalPreview');
                if (!pdfDocCal || !cAct || !cPrev) return;
                const pag = Math.min(pdfDocCal.numPages, Math.max(1, parseInt(document.getElementById('inputCalPag').value || '1', 10)));
                try {
                    const page = await pdfDocCal.getPage(pag);
                    const maxDim = 290;
                    const baseRot = page.rotate || 0;

                    const vp1 = page.getViewport({ scale: 1, rotation: baseRot });
                    const s1 = Math.min(maxDim / vp1.width, maxDim / vp1.height);
                    const vps1 = page.getViewport({ scale: s1, rotation: baseRot });
                    cAct.width = vps1.width; cAct.height = vps1.height;
                    await page.render({ canvasContext: cAct.getContext('2d'), viewport: vps1 }).promise;

                    const rotDest = (baseRot + gradosCal + 360) % 360;
                    const vp2 = page.getViewport({ scale: 1, rotation: rotDest });
                    const s2 = Math.min(maxDim / vp2.width, maxDim / vp2.height);
                    const vps2 = page.getViewport({ scale: s2, rotation: rotDest });
                    cPrev.width = vps2.width; cPrev.height = vps2.height;
                    await page.render({ canvasContext: cPrev.getContext('2d'), viewport: vps2 }).promise;
                } catch (e) {
                    console.warn('Error renderizando vista previa PDF.js:', e);
                }
            }

            document.querySelectorAll('.btn-cal-dir').forEach(btn => {
                btn.addEventListener('click', () => {
                    gradosCal = parseInt(btn.dataset.grados, 10);
                    actualizarBotonesDir();
                    renderPreviewCalidad();
                });
            });
            document.getElementById('inputCalPag')?.addEventListener('change', renderPreviewCalidad);

            document.querySelectorAll('.btn-abrir-revisar-rotacion').forEach(btn => {
                btn.addEventListener('click', async () => {
                    solActual = JSON.parse(btn.dataset.sol);
                    gradosCal = solActual.grados || 90;
                    pdfDocCal = null;
                    blobActualCal = null;

                    document.getElementById('lblModalRotArchivo').textContent = solActual.archivo_original;
                    document.getElementById('inputCalPag').value = solActual.pagina;
                    document.getElementById('lblCalTotalPags').textContent = `/ ${solActual.total_paginas}`;
                    document.getElementById('txtObsCalidadRot').value = '';
                    actualizarBotonesDir();

                    const banner = document.getElementById('bannerGrupoHashCalidad');
                    if (solActual.total_pdfs_grupo > 1) {
                        banner.innerHTML = `<i class="fa-solid fa-layer-group mr-1"></i> Este archivo pertenece a un grupo de <strong>${solActual.total_pdfs_grupo} PDFs con el mismo hash</strong>. Se rotará 1 archivo y se reemplazarán todas las copias guardando <code>hash_anterior</code> y <code>hash_nuevo</code>.`;
                        banner.classList.remove('d-none');
                    } else {
                        banner.classList.add('d-none');
                    }

                    const boxVar = document.getElementById('boxVariasPagsHash');
                    if (Array.isArray(solActual.pags_hash) && solActual.pags_hash.length > 1) {
                        document.getElementById('listaVariasPagsHash').innerHTML = solActual.pags_hash
                            .map(x => `<span class="badge badge-warning mr-1">Pág. ${x.pagina} (${x.grados > 0 ? '+' + x.grados : x.grados}°)</span>`)
                            .join('');
                        boxVar.classList.remove('d-none');
                    } else {
                        boxVar.classList.add('d-none');
                    }

                    const estadoEl = document.getElementById('estadoCargaCalidad');
                    estadoEl.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1"></i> Cargando vista previa del PDF...';

                    if (typeof window.$ !== 'undefined') {
                        window.$('#modalRevisarRotacion').modal('show');
                    }

                    try {
                        // Intentar cargar primero desde VPN si está conectada
                        if (!vpnDirHandle) {
                            const saved = await leerHandleVpnIdb();
                            if (saved && (await saved.queryPermission({ mode: 'read' })) === 'granted') {
                                vpnDirHandle = saved;
                                document.getElementById('lblVpnCalidad').textContent = 'VPN Directo ✓';
                                document.getElementById('btnVpnCalidad').className = 'btn btn-sm btn-success font-weight-bold';
                            }
                        }
                        if (vpnDirHandle || vpnArchivosMapa) {
                            blobActualCal = await leerDesdeVpn(solActual.ruta_origen);
                        }
                        if (!blobActualCal) {
                            const r = await fetch(solActual.url_ver_pdf, { credentials: 'same-origin' });
                            if (!r.ok) throw new Error(`HTTP ${r.status}`);
                            blobActualCal = await r.blob();
                        }
                        const blobUrl = URL.createObjectURL(blobActualCal);
                        pdfDocCal = await window.pdfjsLib.getDocument(blobUrl).promise;
                        document.getElementById('lblCalTotalPags').textContent = `/ ${pdfDocCal.numPages}`;
                        document.getElementById('inputCalPag').max = String(pdfDocCal.numPages);
                        estadoEl.innerHTML = '<span class="text-success font-weight-bold"><i class="fa-solid fa-check mr-1"></i>PDF cargado listo para rotar.</span>';
                        await renderPreviewCalidad();
                    } catch (err) {
                        estadoEl.innerHTML = `<span class="text-danger">No se pudo cargar vista previa (${err.message}). Puedes conectar VPN Directo arriba.</span>`;
                    }
                });
            });

            document.getElementById('btnAplicarRotCalidad')?.addEventListener('click', async () => {
                if (!solActual) return;
                const btn = document.getElementById('btnAplicarRotCalidad');
                const htmlOrig = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1"></i> Rotando y reemplazando...';

                try {
                    const pagSel = Math.max(1, parseInt(document.getElementById('inputCalPag').value || '1', 10));
                    const incluirTodas = document.getElementById('chkIncluirTodasHash')?.checked ?? true;
                    const rotaciones = [{ pagina: pagSel, grados: gradosCal }];
                    if (incluirTodas && Array.isArray(solActual.pags_hash)) {
                        solActual.pags_hash.forEach(item => {
                            if (item.pagina !== pagSel) {
                                rotaciones.push({ pagina: item.pagina, grados: item.grados });
                            }
                        });
                    }

                    const fd = new FormData();
                    fd.append('pagina', String(pagSel));
                    fd.append('grados', String(gradosCal));
                    fd.append('incluir_todas_paginas_hash', incluirTodas ? '1' : '0');
                    fd.append('rotaciones', JSON.stringify(rotaciones));
                    fd.append('observaciones', document.getElementById('txtObsCalidadRot')?.value || '');
                    if (blobActualCal instanceof Blob) {
                        fd.append('pdf_file', blobActualCal, 'calidad_vpn.pdf');
                    }

                    const resp = await fetch(solActual.url_aplicar, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        body: fd,
                    });
                    const data = await resp.json();
                    if (!resp.ok || !data.ok) {
                        throw new Error(data.mensaje || `HTTP ${resp.status}`);
                    }
                    window.location.reload();
                } catch (err) {
                    alert('Error al aplicar rotación: ' + err.message);
                    btn.disabled = false;
                    btn.innerHTML = htmlOrig;
                }
            });

            document.getElementById('btnDescartarRotCalidad')?.addEventListener('click', async () => {
                if (!solActual) return;
                if (!confirm('¿Descartar esta solicitud de rotación?')) return;
                try {
                    const resp = await fetch(solActual.url_descartar, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            observaciones: document.getElementById('txtObsCalidadRot')?.value || 'Descartada por Calidad.',
                        }),
                    });
                    const data = await resp.json();
                    if (!resp.ok || !data.ok) throw new Error(data.mensaje || 'Error');
                    window.location.reload();
                } catch (err) {
                    alert('Error al descartar: ' + err.message);
                }
            });
        })();
    </script>
@endsection
