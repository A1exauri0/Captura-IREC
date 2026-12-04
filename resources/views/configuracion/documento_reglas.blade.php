@extends('layouts.crud')

@section('titulo', 'Documento de Reglas')
@section('crud_modulo', 'Administración')
@section('crud_titulo', 'Documento de Reglas de Captura')
@section('crud_subtitulo', 'Sube nuevas versiones del documento PDF de reglas. Cada nueva versión requiere aceptación obligatoria de los capturistas al entrar a la Estación de Captura.')

@section('contenido')
    <div class="row">
        <!-- Formulario para subir nueva versión -->
        <div class="col-lg-5 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white font-weight-bold text-slate-800">
                    <i class="fa-solid fa-cloud-arrow-up text-sky-600 mr-2"></i>
                    Subir Nueva Versión
                    @if($vigente)
                        <span class="badge badge-info ml-2">Actual: v{{ $vigente->version }}</span>
                    @endif
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.documento_reglas.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="form-group">
                            <label class="font-weight-bold small">Título del documento</label>
                            <input type="text" name="titulo" class="form-control form-control-sm" required maxlength="180"
                                value="{{ old('titulo', $vigente->titulo ?? 'Reglas de Captura IREC') }}">
                        </div>
                        <div class="form-group">
                            <label class="font-weight-bold small">Archivo PDF (máx. 25 MB)</label>
                            <div id="dropzoneDocReglas"
                                class="border rounded p-4 text-center bg-light"
                                style="border: 2px dashed #94a3b8 !important; cursor: pointer; transition: all 0.15s ease;">
                                <input type="file" id="inputDocReglas" name="documento" accept="application/pdf,.pdf" class="d-none" required>
                                <i class="fa-solid fa-file-pdf fa-2x text-danger mb-2 d-block"></i>
                                <div id="lblDropzoneDocReglas" class="font-weight-bold text-slate-700 small">
                                    Arrastra aquí tu archivo PDF o haz clic para seleccionarlo
                                </div>
                                <div id="subDropzoneDocReglas" class="text-xs text-muted mt-1">
                                    Solo archivos .pdf (máximo 25 MB)
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="font-weight-bold small">Notas / cambios de esta versión (opcional)</label>
                            <textarea name="notas_version" rows="3" class="form-control form-control-sm" maxlength="2000"
                                placeholder="Ej. Se actualiza regla de Libro con B opcional y nuevas inconsistencias...">{{ old('notas_version') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm font-weight-bold btn-block">
                            <i class="fa-solid fa-upload mr-1"></i>
                            Subir como Versión v{{ ($vigente->version ?? 0) + 1 }}
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Historial de versiones -->
        <div class="col-lg-7 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="font-weight-bold text-slate-800">
                        <i class="fa-solid fa-code-branch text-indigo-600 mr-2"></i>Historial de Versiones
                    </span>
                    <span class="badge badge-secondary">{{ $documentos->count() }} versión(es)</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0 text-sm align-middle">
                        <thead class="bg-slate-50 text-slate-600 text-xs uppercase">
                            <tr>
                                <th class="px-3">Versión</th>
                                <th>Título / Archivo</th>
                                <th>Subido por</th>
                                <th class="text-center">Aceptaciones</th>
                                <th class="text-center">PDF</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($documentos as $doc)
                                <tr>
                                    <td class="px-3 text-nowrap">
                                        <span class="badge {{ $doc->activo ? 'badge-success' : 'badge-light border' }} px-2 py-1">
                                            v{{ $doc->version }} {{ $doc->activo ? '· VIGENTE' : '' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="font-weight-bold text-slate-800">{{ $doc->titulo }}</div>
                                        <div class="text-xs text-muted">{{ $doc->nombre_original }}</div>
                                        @if($doc->notas_version)
                                            <div class="text-xs text-sky-700 mt-0.5">{{ $doc->notas_version }}</div>
                                        @endif
                                    </td>
                                    <td class="text-xs text-muted">
                                        <div>{{ $doc->subidoPor?->name ?? 'Sistema' }}</div>
                                        <div>{{ $doc->created_at?->format('d/m/Y H:i') }}</div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-info px-2 py-1">{{ (int) $doc->aceptaciones_count }}</span>
                                    </td>
                                    <td class="text-center">
                                        <button type="button"
                                            class="btn btn-xs btn-outline-danger font-weight-bold btn-ver-doc-reglas"
                                            data-url="{{ route('admin.documento_reglas.ver', $doc->id) }}"
                                            data-titulo="{{ $doc->titulo }} (v{{ $doc->version }})"
                                            data-nombre="{{ $doc->nombre_original }}">
                                            <i class="fa-solid fa-file-pdf mr-1"></i>Ver
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        Aún no se ha subido ningún documento de reglas.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Control de aceptación de la versión vigente -->
    @if($vigente)
        @php
            $totalCap = $capturistasActivos->count();
            $totalAceptados = $capturistasActivos->filter(fn ($c) => isset($aceptadosVigenteMap[(int) $c->id]))->count();
        @endphp
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
                <span class="font-weight-bold text-slate-800">
                    <i class="fa-solid fa-user-check text-emerald-600 mr-2"></i>
                    Aceptación de Capturistas — Versión Vigente v{{ $vigente->version }}
                </span>
                <span class="badge {{ $totalAceptados >= $totalCap && $totalCap > 0 ? 'badge-success' : 'badge-warning' }} px-2.5 py-1">
                    {{ $totalAceptados }} / {{ $totalCap }} capturistas han aceptado
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0 text-sm">
                    <thead class="bg-slate-50 text-slate-600 text-xs uppercase">
                        <tr>
                            <th class="px-3">Capturista</th>
                            <th>Usuario</th>
                            <th>Turno</th>
                            <th class="text-center">Estado v{{ $vigente->version }}</th>
                            <th>Fecha de Aceptación</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($capturistasActivos as $cap)
                            @php $ac = $aceptadosVigenteMap[(int) $cap->id] ?? null; @endphp
                            <tr>
                                <td class="px-3 font-weight-bold">{{ $cap->name }}</td>
                                <td class="font-mono text-xs text-muted">{{ $cap->user }}</td>
                                <td><span class="badge badge-light border text-xs">{{ $cap->turno ?: 'Matutino' }}</span></td>
                                <td class="text-center">
                                    @if($ac)
                                        <span class="badge badge-success px-2 py-1"><i class="fa-solid fa-check mr-1"></i>Aceptado</span>
                                    @else
                                        <span class="badge badge-warning px-2 py-1"><i class="fa-solid fa-clock mr-1"></i>Pendiente</span>
                                    @endif
                                </td>
                                <td class="text-xs text-muted">
                                    {{ $ac && $ac->aceptado_en ? $ac->aceptado_en->format('d/m/Y H:i:s') : '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">No hay usuarios con rol Captura activos.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <x-modales.visor-pdf />
@endsection

@section('pos-script')
    <script>
        (function () {
            const dz = document.getElementById('dropzoneDocReglas');
            const input = document.getElementById('inputDocReglas');
            const lbl = document.getElementById('lblDropzoneDocReglas');
            const sub = document.getElementById('subDropzoneDocReglas');

            function actualizarVistaArchivo(file) {
                if (!file) return;
                if (file.type !== 'application/pdf' && !/\.pdf$/i.test(file.name)) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'warning', title: 'Formato no válido', text: 'Solo se permiten archivos PDF.' });
                    } else {
                        alert('Solo se permiten archivos PDF.');
                    }
                    input.value = '';
                    return;
                }
                const mb = (file.size / (1024 * 1024)).toFixed(2);
                lbl.textContent = file.name;
                lbl.classList.add('text-success');
                sub.textContent = `Listo para subir (${mb} MB) — haz clic o arrastra otro para cambiarlo`;
                dz.style.borderColor = '#16a34a';
                dz.style.backgroundColor = '#f0fdf4';
            }

            if (dz && input) {
                dz.addEventListener('click', () => input.click());

                input.addEventListener('change', () => {
                    if (input.files && input.files[0]) {
                        actualizarVistaArchivo(input.files[0]);
                    }
                });

                ['dragenter', 'dragover'].forEach(ev => {
                    dz.addEventListener(ev, (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        dz.style.borderColor = '#0284c7';
                        dz.style.backgroundColor = '#e0f2fe';
                    });
                });

                ['dragleave', 'dragend'].forEach(ev => {
                    dz.addEventListener(ev, (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        if (!input.files || !input.files.length) {
                            dz.style.borderColor = '#94a3b8';
                            dz.style.backgroundColor = '';
                        }
                    });
                });

                dz.addEventListener('drop', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    const files = e.dataTransfer?.files;
                    if (!files || !files.length) return;
                    const dt = new DataTransfer();
                    dt.items.add(files[0]);
                    input.files = dt.files;
                    actualizarVistaArchivo(files[0]);
                });
            }
        })();

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-ver-doc-reglas');
            if (!btn) return;
            if (typeof window.abrirModalVisorPdf === 'function') {
                window.abrirModalVisorPdf({
                    titulo: btn.dataset.titulo || 'Documento de Reglas',
                    badgeTexto: 'REGLAS',
                    badgeClase: 'badge badge-primary',
                    urlPdf: btn.dataset.url || '',
                    nombre: btn.dataset.nombre || '',
                });
            } else if (btn.dataset.url) {
                window.open(btn.dataset.url, '_blank');
            }
        });
    </script>
@endsection
