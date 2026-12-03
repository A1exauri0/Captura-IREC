<?php

namespace App\Console\Commands;

use App\Models\Asistencia;
use App\Models\AuditoriaSellos;
use App\Models\Turno;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class AjustarEntradasAsistenciaCommand extends Command
{
    protected $signature = 'asistencia:ajustar-entradas
                            {--fecha= : Fecha laboral específica (YYYY-MM-DD). Si se omite, procesa todas las fechas}
                            {--dry-run : Muestra los ajustes que se aplicarían sin modificar la base de datos}';

    protected $description = 'Ajusta retroactivamente hora_entrada en asistencia al primer registro del usuario en auditoria_sellos de esa jornada';

    public function handle(): int
    {
        if (!Schema::hasTable('asistencia') || !Schema::hasTable('auditoria_sellos')) {
            $this->error('No se encontraron las tablas asistencia y/o auditoria_sellos.');
            return self::FAILURE;
        }

        $tz = config('app.timezone', 'America/Mexico_City');
        $fechaOpt = trim((string) $this->option('fecha'));
        $dryRun = (bool) $this->option('dry-run');

        $query = Asistencia::with(['usuario.turnoRelacion', 'turno'])
            ->whereNotNull('hora_entrada')
            ->orderBy('fecha_laboral', 'asc')
            ->orderBy('id', 'asc');

        if ($fechaOpt !== '') {
            $query->whereDate('fecha_laboral', $fechaOpt);
        }

        $totalRevisados = 0;
        $totalAjustados = 0;
        $muestra = [];

        $query->chunkById(200, function ($asistencias) use ($tz, $dryRun, &$totalRevisados, &$totalAjustados, &$muestra) {
            foreach ($asistencias as $asistencia) {
                $totalRevisados++;
                $fechaLab = $asistencia->fecha_laboral instanceof Carbon
                    ? $asistencia->fecha_laboral->format('Y-m-d')
                    : substr((string) $asistencia->fecha_laboral, 0, 10);

                $horaEntradaActual = $asistencia->hora_entrada->copy()->timezone($tz);
                $inicioJornada = Carbon::parse($fechaLab . ' 00:00:00', $tz)->format('Y-m-d H:i:s');
                $finLimite = $horaEntradaActual->format('Y-m-d H:i:s');

                $primero = AuditoriaSellos::query()
                    ->where('user_id', $asistencia->user_id)
                    ->whereRaw('COALESCE(fecha_hora, created_at) >= ?', [$inicioJornada])
                    ->whereRaw('COALESCE(fecha_hora, created_at) < ?', [$finLimite])
                    ->orderByRaw('COALESCE(fecha_hora, created_at) ASC')
                    ->selectRaw('COALESCE(fecha_hora, created_at) as primera_hora')
                    ->value('primera_hora');

                if (empty($primero)) {
                    continue;
                }

                $primeraHora = Carbon::parse((string) $primero, $tz);
                if (!$primeraHora->lt($horaEntradaActual)) {
                    continue;
                }

                $turno = $asistencia->turno ?: $asistencia->usuario?->turnoRelacion;
                if (!$turno && !empty($asistencia->turno_nombre)) {
                    $turno = Turno::whereRaw('LOWER(nombre) = ?', [strtolower(trim((string) $asistencia->turno_nombre))])->first();
                }

                $nuevoRetardo = $turno ? $turno->calcularRetardoMinutos($primeraHora, $fechaLab) : 0;
                $nuevoEstatus = $nuevoRetardo > 0 ? 'retardo' : 'a_tiempo';
                $nuevosMinutosTrabajados = $asistencia->hora_salida
                    ? max(0, (int) $primeraHora->diffInMinutes($asistencia->hora_salida->copy()->timezone($tz)))
                    : $asistencia->minutos_trabajados;

                $nota = sprintf(
                    'Entrada ajustada al 1er registro en captura (%s); entrada previa %s.',
                    $primeraHora->format('H:i:s'),
                    $horaEntradaActual->format('H:i:s')
                );
                $obsActual = trim((string) ($asistencia->observaciones ?? ''));
                $nuevaObs = $obsActual !== '' ? ($obsActual . ' | ' . $nota) : $nota;

                if (!$dryRun) {
                    $asistencia->update([
                        'hora_entrada'       => $primeraHora,
                        'minutos_retardo'    => $nuevoRetardo,
                        'estatus'            => $nuevoEstatus,
                        'minutos_trabajados' => $nuevosMinutosTrabajados,
                        'observaciones'      => $nuevaObs,
                    ]);
                }

                $totalAjustados++;
                if (count($muestra) < 15) {
                    $muestra[] = [
                        $fechaLab,
                        $asistencia->usuario?->name ?? ('User #' . $asistencia->user_id),
                        $horaEntradaActual->format('H:i:s'),
                        $primeraHora->format('H:i:s'),
                        "{$asistencia->estatus} ({$asistencia->minutos_retardo}m) -> {$nuevoEstatus} ({$nuevoRetardo}m)",
                    ];
                }
            }
        });

        if (!empty($muestra)) {
            $this->table(['Fecha', 'Usuario', 'Entrada previa', 'Nueva entrada', 'Estatus'], $muestra);
        }

        $prefijo = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$prefijo}Revisados: {$totalRevisados} | Ajustados: {$totalAjustados}");

        return self::SUCCESS;
    }
}
