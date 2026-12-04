@extends('layouts.crud')

@section('titulo', 'Supervisión — Libros')
@section('crud_modulo', 'Supervisión')
@section('crud_titulo', 'Archivos Enviados a Libros')
@section('crud_subtitulo', 'Consulta, revisa en el visor PDF o regresa a origen los expedientes marcados como Mover a Libros.')

@section('contenido')
    <!-- KPIs Rápidos -->
    <div class="row mb-3">
        <div class="col-md-4 mb-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs font-weight-bold text-uppercase text-muted">Total Enviados a Libros</div>
                        <div class="h4 font-weight-bold text-indigo-700 m-0">{{ number_format((int) ($resumen->total_pdfs ?? 0)) }}</div>
                    </div>
                    <span class="badge badge-primary p-2"><i class="fa-solid fa-book fa-lg"></i></span>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs font-weight-bold text-uppercase text-muted">Total de Páginas</div>
                        <div class="h4 font-weight-bold text-slate-800 m-0">{{ number_format((int) ($resumen->total_paginas ?? 0)) }}</div>
                    </div>
                    <span class="badge badge-info p-2"><i class="fa-solid fa-file-lines fa-lg"></i></span>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs font-weight-bold text-uppercase text-muted">Enviados Hoy</div>
                        <div class="h4 font-weight-bold text-emerald-700 m-0">{{ number_format((int) ($resumen->hoy ?? 0)) }}</div>
                    </div>
                    <span class="badge badge-success p-2"><i class="fa-solid fa-calendar-day fa-lg"></i></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filtros -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('admin.libros.index') }}" class="row align-items-end">
                <div class="col-md-3 mb-2">
                    <label class="small font-weight-bold text-muted mb-1">Buscar PDF / Lote / Ruta</label>
                    <input type="text" name="buscar" value="{{ $buscar }}" class="form-control form-control-sm"
                        placeholder="Nombre de archivo, lote, usuario...">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold text-muted mb-1">Delegación</label>
                    <select name="delegacion_id" class="form-control form-control-sm">
                        <option value="">Todas</option>
                        @foreach($delegaciones as $del)
                            <option value="{{ $del->id }}" @selected((string) $delegacionId === (string) $del->id)>
                                {{ $del->clave }} — {{ $del->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold text-muted mb-1">Capturista</label>
                    <select name="user_id" class="form-control form-control-sm">
                        <option value="">Todos</option>
                        @foreach($usuarios as $usr)
                            <option value="{{ $usr->id }}" @selected((string) $userId === (string) $usr->id)>
                                {{ $usr->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold text-muted mb-1">Desde</label>
                    <input type="date" name="inicio" value="{{ $inicio }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold text-muted mb-1">Hasta</label>
                    <input type="date" name="fin" value="{{ $fin }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-1 mb-2 d-flex" style="gap: 4px;">
                    <button type="submit" class="btn btn-sm btn-primary btn-block font-weight-bold" title="Filtrar">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                    @if($buscar !== '' || $delegacionId || $userId || $inicio || $fin)
                        <a href="{{ route('admin.libros.index') }}" class="btn btn-sm btn-outline-secondary" title="Limpiar filtros">
                            <i class="fa-solid fa-xmark"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <!-- Tabla de Archivos -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="font-weight-bold text-slate-800">
                <i class="fa-solid fa-book text-indigo-600 mr-2"></i>Listado de PDFs en Libros
            </span>
            <span class="badge badge-info">{{ number_format($registros->total()) }} registros</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0 align-middle text-sm">
                <thead class="bg-slate-50 text-slate-600 text-xs uppercase">
                    <tr>
                        <th class="px-3">ID</th>
                        <th>Delegación / Lote</th>
                        <th>Archivo Original / Ruta</th>
                        <th class="text-center">Páginas</th>
                        <th>Capturista / Turno</th>
                        <th>Fecha y Hora</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($registros as $r)
                        <tr>
                            <td class="px-3 font-weight-bold text-muted">#{{ $r->id }}</td>
                            <td>
                                <div class="font-weight-bold text-slate-800">
                                    {{ $r->delegacion_nombre ? ($r->delegacion_clave . ' — ' . $r->delegacion_nombre) : 'Sin delegación' }}
                                </div>
                                <div class="text-xs text-muted">Lote: <strong>{{ $r->lote ?: '—' }}</strong></div>
                            </td>
                            <td>
                                <div class="font-weight-bold font-mono text-slate-900">{{ $r->archivo_original }}</div>
                                @if(!empty($r->ruta_origen))
                                    <div class="text-xs font-mono text-muted" style="max-width: 340px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                                        title="{{ $r->ruta_origen }}">{{ $r->ruta_origen }}</div>
                                @endif
                                @if(!empty($r->detalles))
                                    <div class="text-xs text-indigo-700 mt-0.5">{{ $r->detalles }}</div>
                                @endif
                            </td>
                            <td class="text-center">
                                <span class="badge badge-light border">{{ (int) ($r->paginas ?: 0) }} págs</span>
                            </td>
                            <td>
                                <div class="font-weight-bold text-slate-800">{{ $r->usuario_nombre ?: ($r->usuario_login ?: 'Desconocido') }}</div>
                                <span class="badge badge-light border text-xs">{{ $r->turno ?: 'Matutino' }}</span>
                            </td>
                            <td class="text-xs text-muted text-nowrap">
                                {{ $r->fecha_hora ? \Carbon\Carbon::parse($r->fecha_hora)->format('d/m/Y H:i:s') : '—' }}
                            </td>
                            <td class="text-center text-nowrap">
                                <div class="d-inline-flex align-items-center" style="gap: 6px;">
                                    <button type="button"
                                        class="btn btn-xs btn-outline-danger font-weight-bold btn-ver-pdf-libro"
                                        data-url="{{ route('admin.analytics_sellos.reportes.ver_pdf', $r->id) }}"
                                        data-nombre="{{ $r->archivo_original }}"
                                        data-ruta="{{ $r->ruta_origen ?? '' }}"
                                        data-capturista="{{ $r->usuario_nombre ?: ($r->usuario_login ?: 'Desconocido') }}"
                                        data-delegacion="{{ $r->delegacion_nombre ?: 'Sin delegación' }}"
                                        data-detalles="{{ $r->detalles ?: 'Enviado a Libros' }}"
                                        title="Ver PDF en modal">
                                        <i class="fa-solid fa-file-pdf mr-1"></i>Ver PDF
                                    </button>
                                    <button type="button"
                                        class="btn btn-xs btn-outline-warning text-dark font-weight-bold btn-regresar-libro"
                                        data-id="{{ $r->id }}"
                                        data-nombre="{{ $r->archivo_original }}"
                                        title="Regresar PDF a origen para que vuelva a captura">
                                        <i class="fa-solid fa-rotate-left mr-1"></i>Regresar
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-book-open fa-2x d-block mb-2 text-slate-300"></i>
                                No se encontraron archivos enviados a Libros con los filtros actuales.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($registros->hasPages())
            <div class="card-footer bg-white d-flex justify-content-center">
                {{ $registros->links('pagination::bootstrap-4') }}
            </div>
        @endif
    </div>

    <x-modales.visor-pdf />
@endsection

@section('pos-script')
    <script>
        (function () {
            document.addEventListener('click', async function (e) {
                const btnPdf = e.target.closest('.btn-ver-pdf-libro');
                if (btnPdf) {
                    if (typeof window.abrirModalVisorPdf === 'function') {
                        window.abrirModalVisorPdf({
                            titulo: 'Visor de PDF — Libros',
                            badgeTexto: 'MOVER A LIBROS',
                            badgeClase: 'badge badge-primary',
                            footerBg: '#eef2ff',
                            urlPdf: btnPdf.dataset.url || '',
                            rutaOrigen: btnPdf.dataset.ruta || '',
                            nombre: btnPdf.dataset.nombre || '',
                            col1Titulo: 'Detalle',
                            col1Texto: btnPdf.dataset.detalles || 'Enviado a Libros',
                            col2Titulo: 'Capturista',
                            col2Texto: btnPdf.dataset.capturista || '-',
                            col3Titulo: 'Delegación',
                            col3Texto: btnPdf.dataset.delegacion || '-',
                        });
                    } else if (btnPdf.dataset.url) {
                        window.open(btnPdf.dataset.url, '_blank');
                    }
                    return;
                }

                const btnReg = e.target.closest('.btn-regresar-libro');
                if (btnReg) {
                    const id = btnReg.dataset.id;
                    const nombre = btnReg.dataset.nombre || ('#' + id);
                    let confirmado = false;
                    if (typeof Swal !== 'undefined') {
                        const r = await Swal.fire({
                            icon: 'question',
                            title: '¿Regresar PDF a origen?',
                            text: `Se regresará "${nombre}" para que vuelva a estar disponible en captura.`,
                            showCancelButton: true,
                            confirmButtonColor: '#034d6d',
                            confirmButtonText: 'Sí, regresar',
                            cancelButtonText: 'Cancelar',
                        });
                        confirmado = r.isConfirmed;
                    } else {
                        confirmado = confirm(`¿Regresar "${nombre}" a origen?`);
                    }
                    if (!confirmado) return;

                    btnReg.disabled = true;
                    try {
                        const resp = await fetch('{{ route("admin.analytics_sellos.reportes.regresar_pdf") }}', {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            },
                            body: JSON.stringify({ id: Number(id) }),
                        });
                        const data = await resp.json();
                        if (!resp.ok || !data.ok) {
                            throw new Error(data.mensaje || 'No se pudo regresar el archivo.');
                        }
                        if (typeof Swal !== 'undefined') {
                            await Swal.fire({ icon: 'success', title: 'Listo', text: data.mensaje || 'Archivo regresado a origen.' });
                        }
                        window.location.reload();
                    } catch (err) {
                        btnReg.disabled = false;
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Error', text: err.message || 'Error al procesar.' });
                        } else {
                            alert(err.message || 'Error al procesar.');
                        }
                    }
                }
            });
        })();
    </script>
@endsection
