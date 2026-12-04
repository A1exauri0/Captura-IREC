@extends('layouts.app')
@section('titulo', 'Buscador de Sellos')

@section('contenido')
    <style>
        .table-idx th {
            background-color: #034d6d;
            color: #ffffff;
            font-weight: 600;
            font-size: 0.8rem;
            vertical-align: middle;
            white-space: nowrap;
        }

        .table-idx td {
            font-size: 0.82rem;
            vertical-align: middle;
        }

        .bloque-busqueda-input {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 700;
            text-align: center;
            text-transform: uppercase;
            border: 2px solid #cbd5e1;
            border-radius: 8px;
            background-color: #f8fafc;
            height: 38px;
            font-size: 0.92rem;
            padding: 4px 6px;
        }

        .bloque-busqueda-input:focus {
            border-color: #034d6d;
            background-color: #ffffff;
            box-shadow: 0 0 0 2px rgba(3, 77, 109, 0.15);
        }

        .bloque-sep {
            font-weight: 800;
            color: #94a3b8;
            font-size: 1.15rem;
            margin-top: 20px;
            user-select: none;
        }

        .menu-catalogo-bloque {
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 60;
            min-width: 280px;
            max-height: 260px;
            overflow-y: auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.18);
            margin-top: 4px;
        }

        .menu-catalogo-item {
            padding: 6px 10px;
            font-size: 0.78rem;
            cursor: pointer;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .menu-catalogo-item:hover {
            background-color: #e0f2fe;
            color: #034d6d;
        }
    </style>

    <div class="card mb-3 border-0 shadow-sm">
        <div class="card-body py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: 10px;">
                <div>
                    <h1 class="h5 font-weight-bold m-0" style="color: #034d6d;">
                        <i class="fa-solid fa-file-magnifying-glass mr-2"></i>BUSCADOR DE SELLOS
                    </h1>
                    <p class="text-xs text-muted m-0 mt-1">
                        Llena uno o varios bloques (igual que en Estación de Captura). Los campos vacíos buscan cualquier
                        coincidencia y al abrir un PDF se guarda en caché SSD del servidor.
                    </p>
                </div>
                <span id="previewPatronBusqueda"
                    class="badge badge-light border font-mono text-xs px-2.5 py-1.5 text-slate-700"></span>
            </div>

            <form method="GET" action="{{ route('admin.indice_pdfs.buscar') }}" id="formBuscadorIndice">
                <div class="p-3 bg-slate-50 border rounded">
                    <div class="d-flex flex-wrap align-items-end" style="gap: 6px;">
                        <!-- 1. Delegación (con dropdown) -->
                        <div class="position-relative" style="width: 175px;">
                            <label for="b_del" class="d-block text-center text-xs font-weight-bold text-slate-600 mb-1">1.
                                Del.</label>
                            <select id="b_del" name="b_del" class="form-control bloque-busqueda-input text-left px-2"
                                style="font-size: 0.82rem;">
                                <option value="">* Todas</option>
                                @foreach($delegaciones as $del)
                                    <option value="{{ $del['clave'] }}" {{ ($bloques['del'] ?? '') === $del['clave'] ? 'selected' : '' }}>
                                        {{ $del['clave'] }} - {{ $del['nombre'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <span class="bloque-sep">_</span>

                        <!-- 2. Sección -->
                        <div style="width: 68px;">
                            <label for="b_sec" class="d-block text-center text-xs font-weight-bold text-slate-600 mb-1">2.
                                Secc.</label>
                            <input type="text" id="b_sec" name="b_sec" value="{{ $bloques['sec'] ?? '' }}" maxlength="2"
                                placeholder="01" class="form-control bloque-busqueda-input" autocomplete="off">
                        </div>
                        <span class="bloque-sep">_</span>

                        <!-- 3. Libro -->
                        <div style="width: 78px;">
                            <label for="b_lib" class="d-block text-center text-xs font-weight-bold text-slate-600 mb-1">3.
                                Libro</label>
                            <input type="text" id="b_lib" name="b_lib" value="{{ $bloques['lib'] ?? '' }}" maxlength="5"
                                placeholder="14" class="form-control bloque-busqueda-input" autocomplete="off">
                        </div>
                        <span class="bloque-sep">_</span>

                        <!-- 4. Tomo -->
                        <div style="width: 130px;">
                            <label for="b_tomo" class="d-block text-center text-xs font-weight-bold text-slate-600 mb-1">4.
                                Tomo</label>
                            <input type="text" id="b_tomo" name="b_tomo" value="{{ $bloques['tomo'] ?? '' }}" maxlength="30"
                                placeholder="00 / AUXILIAR" class="form-control bloque-busqueda-input" autocomplete="off">
                        </div>
                        <span class="bloque-sep">_</span>

                        <!-- 5. Volumen -->
                        <div style="width: 68px;">
                            <label for="b_vol" class="d-block text-center text-xs font-weight-bold text-slate-600 mb-1">5.
                                Vol.</label>
                            <input type="text" id="b_vol" name="b_vol" value="{{ $bloques['vol'] ?? '' }}" maxlength="3"
                                placeholder="00" class="form-control bloque-busqueda-input" autocomplete="off">
                        </div>
                        <span class="bloque-sep">_</span>

                        <!-- 6. Fraccionamiento (con catálogo desplegable y buscador) -->
                        <div class="position-relative" style="width: 215px;">
                            <div class="d-flex align-items-center justify-content-center mb-1" style="gap: 4px;">
                                <label for="b_fracc" class="text-xs font-weight-bold text-slate-600 m-0">6. Fracc.</label>
                                <button type="button" id="btnToggleCatFracc"
                                    class="btn btn-xs btn-outline-primary py-0 px-1.5"
                                    style="font-size: 0.68rem; line-height: 1.3;"
                                    title="Abrir catálogo de Fraccionamientos y Colonias">
                                    Catálogo ▾
                                </button>
                            </div>
                            <input type="text" id="b_fracc" name="b_fracc" value="{{ $bloques['fracc'] ?? '' }}"
                                maxlength="55" placeholder="00 / FRACC..." class="form-control bloque-busqueda-input"
                                autocomplete="off">
                            <div id="menuCatFracc" class="menu-catalogo-bloque d-none">
                                <div class="p-2 bg-slate-50 border-bottom sticky-top">
                                    <input type="text" id="buscarCatFracc" class="form-control form-control-sm"
                                        placeholder="Filtrar fraccionamiento o #libro...">
                                </div>
                                <div id="listaCatFracc"></div>
                            </div>
                        </div>
                        <span class="bloque-sep">_</span>

                        <!-- 7. Año -->
                        <div style="width: 82px;">
                            <label for="b_anio" class="d-block text-center text-xs font-weight-bold text-slate-600 mb-1">7.
                                Año</label>
                            <input type="text" id="b_anio" name="b_anio" value="{{ $bloques['anio'] ?? '' }}" maxlength="4"
                                placeholder="2010" class="form-control bloque-busqueda-input" autocomplete="off">
                        </div>
                        <span class="bloque-sep">_</span>

                        <!-- 8. Inscripción -->
                        <div style="width: 88px;">
                            <label for="b_inscr" class="d-block text-center text-xs font-weight-bold text-slate-600 mb-1">8.
                                Inscr.</label>
                            <input type="text" id="b_inscr" name="b_inscr" value="{{ $bloques['inscr'] ?? '' }}"
                                maxlength="6" placeholder="2782" class="form-control bloque-busqueda-input"
                                autocomplete="off">
                        </div>
                        <span class="bloque-sep">_</span>

                        <!-- 9. Bis -->
                        <div style="width: 66px;">
                            <label for="b_bis" class="d-block text-center text-xs font-weight-bold text-slate-600 mb-1">9.
                                Bis</label>
                            <input type="text" id="b_bis" name="b_bis" value="{{ $bloques['bis'] ?? '' }}" maxlength="3"
                                placeholder="00" class="form-control bloque-busqueda-input" autocomplete="off">
                        </div>

                        <!-- Botones Buscar / Limpiar -->
                        <div class="d-flex align-items-center ml-auto pt-2" style="gap: 6px;">
                            <button type="submit" class="btn btn-sm btn-primary font-weight-bold px-4"
                                style="background-color:#034d6d;border-color:#034d6d; height: 38px;">
                                <i class="fa-solid fa-magnifying-glass mr-1"></i> Buscar
                            </button>
                            <a href="{{ route('admin.indice_pdfs.buscar') }}"
                                class="btn btn-sm btn-light border d-flex align-items-center justify-content-center"
                                style="height: 38px; width: 38px;" title="Limpiar búsqueda">
                                <i class="fa-solid fa-eraser"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @if(!$busquedaEjecutada)
        <div class="card border-0 shadow-sm">
            <div class="card-body py-5 text-center text-muted">
                <i class="fa-solid fa-magnifying-glass text-sky-600 mb-3" style="font-size: 2.2rem; opacity: 0.65;"></i>
                <h6 class="font-weight-bold text-slate-700 mb-1">Ingresa uno o más bloques para buscar en el índice de PDFs</h6>
                <p class="text-xs m-0">Ejemplo: selecciona Delegación <strong>01</strong>, Año <strong>2009</strong> e Inscr.
                    <strong>2782</strong> para ver todas las coincidencias.</p>
            </div>
        </div>
    @else
        <div class="card border-0 shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fa-solid fa-file-pdf mr-2 text-danger"></i>Resultados en
                    <code>indice_archivos_pdfs</code></span>
                <span class="badge badge-info">
                    Página {{ $resultados->currentPage() }} · {{ $resultados->count() }} resultado(s) mostrados
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-idx mb-0">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 75px;">#ID</th>
                                <th>Nombre / Ruta</th>
                                <th>Delegación</th>
                                <th class="text-center">Págs</th>
                                <th>Hash SHA-256</th>
                                <th class="text-center">Estado</th>
                                <th>Observaciones</th>
                                <th class="text-center" style="width: 110px;">PDF</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($resultados as $pdf)
                                <tr>
                                    <td class="text-center font-weight-bold text-slate-700">#{{ $pdf->id }}</td>
                                    <td>
                                        <div class="font-weight-bold text-dark">{{ $pdf->nombre }}</div>
                                        @if($pdf->ruta)
                                            <div class="text-xs font-mono text-slate-500"
                                                style="max-width: 340px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                                                title="{{ $pdf->ruta }}">
                                                {{ $pdf->ruta }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="small">{{ $pdf->delegacion ?: '-' }}</td>
                                    <td class="text-center font-weight-bold">{{ $pdf->paginas ?? 0 }}</td>
                                    <td>
                                        @if($pdf->hash)
                                            <div class="d-flex align-items-center" style="gap: 4px;">
                                                <code class="text-xs text-slate-700"
                                                    title="{{ $pdf->hash }}">{{ substr($pdf->hash, 0, 12) }}…</code>
                                                <button type="button" class="btn btn-xs btn-light border px-1 py-0 btn-copiar-hash"
                                                    data-hash="{{ $pdf->hash }}" title="Copiar hash completo">
                                                    <i class="fa-regular fa-copy" style="font-size: 0.7rem;"></i>
                                                </button>
                                            </div>
                                        @else
                                            <span class="text-xs text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-center text-nowrap">
                                        @if($pdf->trabajado)
                                            <span class="badge badge-success px-2 py-0.5">Trabajado</span>
                                        @elseif($pdf->asignado_a)
                                            <span class="badge badge-info px-2 py-0.5">En captura</span>
                                        @else
                                            <span class="badge badge-warning px-2 py-0.5">Pendiente</span>
                                        @endif
                                        @if($pdf->cacheado)
                                            <span class="badge badge-primary px-1.5 py-0.5"
                                                title="Disponible en caché SSD del servidor">SSD</span>
                                        @endif
                                        @if(isset($pdf->para_trabajar) && !$pdf->para_trabajar)
                                            <span class="badge badge-secondary px-1.5 py-0.5"
                                                title="Excluido (para_trabajar = 0)">Excluido</span>
                                        @endif
                                    </td>
                                    <td class="small text-muted" style="max-width: 200px;">{{ $pdf->observaciones ?: '—' }}</td>
                                    <td class="text-center text-nowrap">
                                        <button type="button"
                                            class="btn btn-xs btn-outline-danger font-weight-bold btn-ver-pdf-indice"
                                            data-id="{{ $pdf->id }}" data-nombre="{{ $pdf->nombre }}"
                                            data-ruta-origen="{{ $pdf->ruta ?? '' }}"
                                            data-url-pdf="{{ route('admin.indice_pdfs.ver_pdf', $pdf->id) }}"
                                            data-delegacion="{{ $pdf->delegacion ?: '-' }}" data-paginas="{{ $pdf->paginas ?? 0 }}"
                                            data-trabajado="{{ $pdf->trabajado ? 'TRABAJADO' : 'PENDIENTE' }}"
                                            data-observaciones="{{ $pdf->observaciones ?: '—' }}"
                                            title="Ver PDF en modal (y guardar en caché SSD del servidor)">
                                            <i class="fa-solid fa-file-pdf mr-1"></i>Ver PDF
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
                                        <i class="fa-solid fa-folder-open text-slate-300 text-2xl d-block mb-2"></i>
                                        No se encontraron PDFs en <code>indice_archivos_pdfs</code> con esos bloques.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($resultados->hasPages())
                <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">
                    <span class="text-xs text-muted">Página {{ $resultados->currentPage() }}</span>
                    <div>
                        {{ $resultados->links('pagination::simple-bootstrap-4') }}
                    </div>
                </div>
            @endif
        </div>
    @endif

    <x-modales.visor-pdf />

    <script>
        $(document).ready(function () {
            const CATALOGO_FRACC = @json($catalogoFraccionamientos ?? []);
            const $bloquesInputs = $('.bloque-busqueda-input');

            function actualizarPreviewPatron() {
                const partes = $bloquesInputs.map(function () {
                    const v = ($(this).val() || '').trim().toUpperCase().replace(/\s+/g, '_');
                    return v !== '' ? v : '*';
                }).get();
                $('#previewPatronBusqueda').text('Patrón: ' + partes.join('_'));
            }

            $bloquesInputs.on('input change', actualizarPreviewPatron);

            // Navegación rápida entre bloques con "_" o Backspace
            $bloquesInputs.filter('input').on('keydown', function (e) {
                const idx = $bloquesInputs.index(this);
                if (e.key === '_' && this.id !== 'b_tomo' && this.id !== 'b_fracc') {
                    e.preventDefault();
                    if (idx < $bloquesInputs.length - 1) $bloquesInputs.eq(idx + 1).focus().select();
                } else if (e.key === 'Backspace' && this.value === '' && idx > 0) {
                    e.preventDefault();
                    $bloquesInputs.eq(idx - 1).focus();
                }
            });

            // Pegado inteligente de nombre completo en b_sec o cualquier bloque
            $bloquesInputs.filter('input').on('paste', function (e) {
                const txt = (e.originalEvent?.clipboardData || window.clipboardData)?.getData('text') || '';
                const limpio = txt.trim().replace(/\.pdf$/i, '');
                if (limpio.includes('_')) {
                    const partes = limpio.split('_');
                    if (partes.length >= 9) {
                        e.preventDefault();
                        $('#b_del').val(partes[0] || '');
                        $('#b_sec').val(partes[1] || '');
                        $('#b_lib').val(partes[2] || '');
                        $('#b_tomo').val(partes[3] || '');
                        $('#b_vol').val(partes[4] || '');
                        $('#b_fracc').val(partes.slice(5, partes.length - 3).join('_') || '');
                        $('#b_anio').val(partes[partes.length - 3] || '');
                        $('#b_inscr').val(partes[partes.length - 2] || '');
                        $('#b_bis').val(partes[partes.length - 1] || '');
                        actualizarPreviewPatron();
                    }
                }
            });

            // Catálogo desplegable de Fraccionamientos (Bloque 6)
            const $menuFracc = $('#menuCatFracc');
            const $listaFracc = $('#listaCatFracc');
            const $buscarFracc = $('#buscarCatFracc');

            function renderCatalogoFracc(filtro) {
                const q = (filtro || '').trim().toUpperCase();
                const items = [
                    { id: '00', nombre: 'Sin fraccionamiento (00)', valor: '00' },
                    { id: 'GEN', nombre: 'FRACCIONAMIENTOS Y COLONIAS', valor: 'FRACCIONAMIENTOS_Y_COLONIAS' },
                    ...CATALOGO_FRACC
                ].filter(it => {
                    if (!q) return true;
                    return String(it.id).includes(q)
                        || String(it.nombre || '').toUpperCase().includes(q)
                        || String(it.valor || '').toUpperCase().includes(q);
                }).slice(0, 80);

                if (!items.length) {
                    $listaFracc.html('<div class="p-3 text-center text-xs text-muted">Sin coincidencias en el catálogo.</div>');
                    return;
                }

                $listaFracc.html(items.map(it => `
                <div class="menu-catalogo-item" data-valor="${it.valor}">
                    <span class="text-truncate font-weight-bold">${it.nombre}</span>
                    <span class="badge badge-light border font-mono">${it.id}</span>
                </div>
            `).join(''));
            }

            $('#btnToggleCatFracc').on('click', function (e) {
                e.stopPropagation();
                const estabaOculto = $menuFracc.hasClass('d-none');
                if (estabaOculto) {
                    renderCatalogoFracc($buscarFracc.val() || $('#b_fracc').val());
                    $menuFracc.removeClass('d-none');
                    setTimeout(() => $buscarFracc.focus(), 40);
                } else {
                    $menuFracc.addClass('d-none');
                }
            });

            $buscarFracc.on('input', function () {
                renderCatalogoFracc(this.value);
            });

            $listaFracc.on('click', '.menu-catalogo-item', function () {
                $('#b_fracc').val($(this).data('valor') || '');
                $menuFracc.addClass('d-none');
                actualizarPreviewPatron();
                $('#b_anio').focus();
            });

            $(document).on('click', function (e) {
                if (!$(e.target).closest('#menuCatFracc, #btnToggleCatFracc').length) {
                    $menuFracc.addClass('d-none');
                }
            });

            actualizarPreviewPatron();

            // Abrir visor modal (guarda automáticamente en caché SSD del servidor al consultar vía urlPdf)
            $(document).on('click', '.btn-ver-pdf-indice', function () {
                if (typeof window.abrirModalVisorPdf !== 'function') return;
                const d = this.dataset;
                const esTrabajado = d.trabajado === 'TRABAJADO';

                window.abrirModalVisorPdf({
                    titulo: `Visor de PDF — Índice #${d.id}`,
                    badgeTexto: d.trabajado || 'PENDIENTE',
                    badgeClase: esTrabajado ? 'badge badge-success font-weight-bold' : 'badge badge-warning font-weight-bold',
                    footerBg: esTrabajado ? '#f0fdf4' : '#fffbeb',
                    urlPdf: d.urlPdf,
                    rutaOrigen: d.rutaOrigen || '',
                    nombre: d.nombre || ('PDF #' + d.id),
                    col1Titulo: 'Delegación',
                    col1Texto: d.delegacion || '-',
                    col2Titulo: 'Páginas',
                    col2Texto: `${d.paginas || 0} pág(s)`,
                    col3Titulo: 'Observaciones',
                    col3Texto: d.observaciones || '—',
                });
            });

            $(document).on('click', '.btn-copiar-hash', function () {
                const hash = $(this).data('hash');
                if (!hash || !navigator.clipboard) return;
                navigator.clipboard.writeText(hash).then(() => {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'success',
                            title: 'Hash copiado al portapapeles',
                            showConfirmButton: false,
                            timer: 1600,
                        });
                    }
                });
            });
        });
    </script>
@endsection