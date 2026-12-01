@extends('layouts.app')
@section('titulo', 'Errores Reportados por Capturistas')

@section('contenido')
<div class="space-y-4 pb-8">
    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-2.5 rounded-xl text-sm font-semibold">
            <i class="fa-solid fa-circle-check mr-1.5"></i> {{ session('success') }}
        </div>
    @endif

    <!-- Encabezado y filtros -->
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
            <div>
                <h1 class="text-base font-extrabold text-slate-900 flex items-center gap-2 m-0">
                    <i class="fa-solid fa-bug text-rose-600"></i> Errores Reportados por Capturistas
                </h1>
                <p class="text-xs text-slate-500 mt-0.5 mb-0">
                    Incidencias y fallas técnicas del sistema reportadas por los capturistas.
                </p>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.reportes_errores.index') }}" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Estado</label>
                <select name="estado" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="">Todos</option>
                    <option value="pendiente" {{ $estado === 'pendiente' ? 'selected' : '' }}>Pendientes</option>
                    <option value="en_revision" {{ $estado === 'en_revision' ? 'selected' : '' }}>En Revisión</option>
                    <option value="resuelto" {{ $estado === 'resuelto' ? 'selected' : '' }}>Resueltos</option>
                </select>
            </div>
            <div class="flex-1 min-w-[220px]">
                <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Buscar</label>
                <input type="text" name="buscar" value="{{ $buscar }}" class="form-control form-control-sm"
                    placeholder="Usuario, tipo de error, descripción o detalle técnico...">
            </div>
            <button type="submit" class="btn btn-sm btn-primary font-weight-bold px-3">
                <i class="fa-solid fa-magnifying-glass mr-1"></i> Filtrar
            </button>
            @if($estado !== '' || $buscar !== '')
                <a href="{{ route('admin.reportes_errores.index') }}" class="btn btn-sm btn-outline-secondary">Limpiar</a>
            @endif
        </form>
    </div>

    <!-- KPIs -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-rose-200 px-4 py-3 shadow-sm">
            <span class="text-[11px] font-bold uppercase text-rose-700 block">Pendientes</span>
            <div class="text-2xl font-extrabold text-rose-700">{{ number_format($kpis['pendientes']) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 px-4 py-3 shadow-sm">
            <span class="text-[11px] font-bold uppercase text-amber-700 block">En Revisión</span>
            <div class="text-2xl font-extrabold text-amber-700">{{ number_format($kpis['en_revision']) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 px-4 py-3 shadow-sm">
            <span class="text-[11px] font-bold uppercase text-emerald-700 block">Resueltos</span>
            <div class="text-2xl font-extrabold text-emerald-700">{{ number_format($kpis['resueltos']) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 px-4 py-3 shadow-sm">
            <span class="text-[11px] font-bold uppercase text-slate-600 block">Total Reportes</span>
            <div class="text-2xl font-extrabold text-slate-900">{{ number_format($kpis['total']) }}</div>
        </div>
    </div>

    <!-- Tabla de reportes -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-800 text-white uppercase text-[11px]">
                    <tr>
                        <th class="px-3 py-2.5 text-center">#ID</th>
                        <th class="px-3 py-2.5">Capturista / Fecha</th>
                        <th class="px-3 py-2.5">Tipo de Error</th>
                        <th class="px-3 py-2.5">Descripción y Detalle Técnico</th>
                        <th class="px-3 py-2.5 text-center">Estado</th>
                        <th class="px-3 py-2.5" style="min-width: 240px;">Seguimiento</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($reportes as $rep)
                        <tr class="hover:bg-slate-50/80 {{ $rep->estado === 'pendiente' ? 'bg-rose-50/30' : '' }}">
                            <td class="px-3 py-2.5 text-center font-mono font-bold text-slate-700">#{{ $rep->id }}</td>
                            <td class="px-3 py-2.5">
                                <div class="font-bold text-slate-900">{{ $rep->usuario?->name ?? 'Usuario #' . $rep->user_id }}</div>
                                <div class="text-[11px] text-slate-500">{{ $rep->created_at?->format('d/m/Y H:i:s') }}</div>
                                @if($rep->delegacion)
                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-semibold">{{ $rep->delegacion->nombre }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="inline-block px-2 py-0.5 rounded font-bold bg-rose-100 text-rose-800 text-[11px]">
                                    {{ $rep->tipo_error }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 max-w-[380px]">
                                <div class="text-slate-800 font-medium whitespace-pre-line">{{ $rep->descripcion }}</div>
                                @if($rep->error_tecnico)
                                    <details class="mt-1.5">
                                        <summary class="cursor-pointer text-[11px] font-bold text-sky-700 hover:underline">Ver detalle técnico capturado</summary>
                                        <pre class="mt-1 p-2 rounded bg-slate-900 text-amber-200 text-[10px] overflow-x-auto max-h-40 whitespace-pre-wrap">{{ $rep->error_tecnico }}</pre>
                                    </details>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                @if($rep->estado === 'resuelto')
                                    <span class="inline-block px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]">RESUELTO</span>
                                @elseif($rep->estado === 'en_revision')
                                    <span class="inline-block px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold text-[10px]">EN REVISIÓN</span>
                                @else
                                    <span class="inline-block px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[10px]">PENDIENTE</span>
                                @endif
                                @if($rep->atendidoPor)
                                    <div class="text-[10px] text-slate-500 mt-1">{{ $rep->atendidoPor->name }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <form method="POST" action="{{ route('admin.reportes_errores.actualizar', $rep->id) }}" class="space-y-1.5">
                                    @csrf
                                    <div class="flex items-center gap-1.5">
                                        <select name="estado" class="form-control form-control-sm text-xs">
                                            <option value="pendiente" {{ $rep->estado === 'pendiente' ? 'selected' : '' }}>Pendiente</option>
                                            <option value="en_revision" {{ $rep->estado === 'en_revision' ? 'selected' : '' }}>En Revisión</option>
                                            <option value="resuelto" {{ $rep->estado === 'resuelto' ? 'selected' : '' }}>Resuelto</option>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-primary px-2.5 text-xs font-weight-bold">Guardar</button>
                                    </div>
                                    <input type="text" name="notas_admin" value="{{ $rep->notas_admin }}"
                                        class="form-control form-control-sm text-xs" placeholder="Nota de solución...">
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-400">
                                <i class="fa-solid fa-circle-check text-emerald-500 text-xl block mb-1"></i>
                                No hay errores reportados con los filtros seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($reportes->hasPages())
            <div class="px-4 py-3 border-t border-slate-200">
                {{ $reportes->links('pagination::bootstrap-4') }}
            </div>
        @endif
    </div>
</div>
@endsection
