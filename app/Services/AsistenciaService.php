<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\AuditoriaSellos;
use App\Models\Huella;
use App\Models\Turno;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AsistenciaService
{
    /**
     * Registra un evento biométrico (entrada o salida) para un usuario,
     * usando siempre la hora oficial del servidor y la fecha laboral según su turno.
     */
    public function registrarChequeo(
        User $usuario,
        ?Huella $huella = null,
        array $meta = [],
        ?Carbon $ahora = null
    ): array {
        $tz = config('app.timezone', 'America/Mexico_City');
        $ahora = ($ahora ? $ahora->copy() : now())->timezone($tz);

        if (!$usuario->estatus) {
            return [
                'ok'           => false,
                'accion'       => 'usuario_inactivo',
                'mensaje'      => "El usuario {$usuario->name} se encuentra inactivo en el sistema.",
                'hora_servidor'=> $ahora->format('Y-m-d H:i:s'),
                'asistencia'   => null,
            ];
        }

        $turno = $usuario->turnoRelacion;
        if (!$turno && !empty($usuario->turno)) {
            $turno = Turno::whereRaw('LOWER(nombre) = ?', [strtolower(trim($usuario->turno))])->first();
        }

        $turnoNombre = $turno?->nombre ?? $usuario->turno ?? 'Sin turno';
        $fechaLaboral = FechaLaboralService::calcular($ahora->format('Y-m-d H:i:s'), $turnoNombre);
        if ($fechaLaboral === 'Sin Fecha') {
            $fechaLaboral = $ahora->toDateString();
        }

        $score = isset($meta['score']) && is_numeric($meta['score']) ? (int) $meta['score'] : null;
        $dispositivo = isset($meta['dispositivo']) ? mb_substr(trim((string) $meta['dispositivo']), 0, 100) : null;
        $confirmarSalidaTemprana = !empty($meta['confirmar_salida_temprana']);
        $soloEntrada = !empty($meta['solo_entrada']);
        $soloSalidaEnHora = !empty($meta['solo_salida_en_hora']);
        $antiReboteMin = max(0, (int) config('services.biometrico.antirebote_minutos', 5));

        return DB::transaction(function () use (
            $usuario,
            $huella,
            $turno,
            $turnoNombre,
            $fechaLaboral,
            $ahora,
            $score,
            $dispositivo,
            $confirmarSalidaTemprana,
            $soloEntrada,
            $soloSalidaEnHora,
            $antiReboteMin
        ) {
            if ($huella) {
                $huella->forceFill(['ultimo_uso_en' => $ahora])->save();
            }

            $asistencia = Asistencia::where('user_id', $usuario->id)
                ->whereDate('fecha_laboral', $fechaLaboral)
                ->lockForUpdate()
                ->first();

            // 1) Primer chequeo de la jornada -> ENTRADA
            if (!$asistencia) {
                $horaEntradaEfectiva = $ahora->copy();
                $observacionAjuste = null;
                $primerRegistro = $this->obtenerPrimerRegistroAuditoria(
                    $usuario->id,
                    $fechaLaboral,
                    $ahora,
                    $ahora->timezoneName
                );

                if ($primerRegistro && $primerRegistro->lt($ahora)) {
                    $horaEntradaEfectiva = $primerRegistro;
                    $observacionAjuste = sprintf(
                        'Entrada ajustada al 1er registro en captura (%s); chequeo biométrico %s.',
                        $horaEntradaEfectiva->format('H:i:s'),
                        $ahora->format('H:i:s')
                    );
                }

                $minutosRetardo = $turno
                    ? $turno->calcularRetardoMinutos($horaEntradaEfectiva, $fechaLaboral)
                    : 0;
                $estatus = $minutosRetardo > 0 ? 'retardo' : 'a_tiempo';

                $asistencia = Asistencia::create([
                    'user_id'               => $usuario->id,
                    'turno_id'              => $turno?->id,
                    'huella_id'             => $huella?->id,
                    'turno_nombre'          => $turnoNombre,
                    'hora_entrada_esperada' => $turno?->hora_entrada,
                    'hora_salida_esperada'  => $turno?->hora_salida,
                    'fecha_laboral'         => $fechaLaboral,
                    'hora_entrada'          => $horaEntradaEfectiva,
                    'minutos_retardo'       => $minutosRetardo,
                    'estatus'               => $estatus,
                    'score_entrada'         => $score,
                    'dispositivo_entrada'   => $dispositivo,
                    'observaciones'         => $observacionAjuste,
                ]);

                $sufijoAjuste = $observacionAjuste
                    ? " — ajustada por 1er registro en captura (chequeo {$ahora->format('H:i:s')})"
                    : '';

                $mensaje = $estatus === 'retardo'
                    ? "Entrada registrada con retardo de {$minutosRetardo} min ({$horaEntradaEfectiva->format('H:i:s')}{$sufijoAjuste})."
                    : "Entrada registrada a tiempo ({$horaEntradaEfectiva->format('H:i:s')}{$sufijoAjuste}).";

                return [
                    'ok'               => true,
                    'accion'           => 'entrada',
                    'estatus'          => $estatus,
                    'minutos_retardo'  => $minutosRetardo,
                    'entrada_ajustada' => $observacionAjuste !== null,
                    'mensaje'          => $mensaje,
                    'hora_servidor'    => $ahora->format('Y-m-d H:i:s'),
                    'asistencia'       => $asistencia->fresh(['usuario', 'turno', 'huella']),
                ];
            }

            // Modo kiosco solo-entrada: si ya existe asistencia hoy, jamás registrar salida ni duplicar entrada
            if ($soloEntrada) {
                $horaEntradaPrev = $asistencia->hora_entrada?->copy()->timezone($ahora->getTimezone());
                $horaTxt = $horaEntradaPrev ? $horaEntradaPrev->format('H:i:s') : '--:--:--';

                return [
                    'ok'              => true,
                    'accion'          => 'entrada_ya_registrada',
                    'estatus'         => $asistencia->estatus,
                    'minutos_retardo' => $asistencia->minutos_retardo,
                    'mensaje'         => "Tu entrada de hoy ya quedó registrada a las {$horaTxt}. Solo se permite un registro de entrada.",
                    'hora_servidor'   => $ahora->format('Y-m-d H:i:s'),
                    'asistencia'      => $asistencia->load(['usuario.turnoRelacion', 'turno', 'huella']),
                ];
            }

            // 2) Ya tiene entrada y aún no tiene salida
            if ($asistencia->hora_salida === null) {
                $horaEntrada = $asistencia->hora_entrada->copy()->timezone($ahora->getTimezone());
                // Usar la marca más reciente entre hora_entrada y created_at para no romper el antirebote cuando la entrada se ajustó hacia atrás
                $createdAtLocal = $asistencia->created_at?->copy()->timezone($ahora->getTimezone());
                $referenciaAntirebote = ($createdAtLocal && $createdAtLocal->gt($horaEntrada) && $createdAtLocal->lte($ahora))
                    ? $createdAtLocal
                    : $horaEntrada;
                $segundosTranscurridos = $referenciaAntirebote->diffInSeconds($ahora, false);

                if ($segundosTranscurridos < ($antiReboteMin * 60)) {
                    $minutosRestantes = max(1, (int) ceil((($antiReboteMin * 60) - max(0, $segundosTranscurridos)) / 60));

                    return [
                        'ok'            => true,
                        'accion'        => 'antirebote',
                        'estatus'       => $asistencia->estatus,
                        'minutos_retardo' => $asistencia->minutos_retardo,
                        'mensaje'       => "Tu entrada ya quedó registrada a las {$horaEntrada->format('H:i:s')}. Intenta nuevamente en {$minutosRestantes} min si deseas registrar salida.",
                        'hora_servidor' => $ahora->format('Y-m-d H:i:s'),
                        'asistencia'    => $asistencia->load(['usuario', 'turno', 'huella']),
                    ];
                }

                // Validar si está intentando registrar salida antes de su hora de salida esperada
                // Respetar siempre el turno vigente del usuario en BD
                $horaSalStr = trim((string) ($turno?->hora_salida ?? $asistencia->hora_salida_esperada ?? ''));
                $horaEntStr = trim((string) ($turno?->hora_entrada ?? $asistencia->hora_entrada_esperada ?? ''));
                if (($soloSalidaEnHora || !$confirmarSalidaTemprana) && $horaSalStr !== '') {
                    try {
                        $tzObj = $ahora->getTimezone();
                        $salidaEsperada = Carbon::parse($fechaLaboral . ' ' . substr($horaSalStr, 0, 8), $tzObj);
                        if ($horaEntStr !== '') {
                            $entradaEsperada = Carbon::parse($fechaLaboral . ' ' . substr($horaEntStr, 0, 8), $tzObj);
                            if ($salidaEsperada->lte($entradaEsperada)) {
                                // Turno nocturno que cruza medianoche
                                $salidaEsperada->addDay();
                            }
                        }

                        if ($ahora->lt($salidaEsperada)) {
                            $minFaltantes = max(1, (int) ceil($ahora->diffInSeconds($salidaEsperada, false) / 60));

                            if ($soloSalidaEnHora) {
                                return [
                                    'ok'                       => true,
                                    'accion'                   => 'salida_no_permitida_aun',
                                    'requiere_confirmacion'    => false,
                                    'hora_salida_esperada'     => $salidaEsperada->format('H:i'),
                                    'minutos_faltantes_salida' => $minFaltantes,
                                    'estatus'                  => $asistencia->estatus,
                                    'minutos_retardo'          => $asistencia->minutos_retardo,
                                    'mensaje'                  => "Tu salida solo puede registrarse a partir de las {$salidaEsperada->format('H:i')} según tu turno (faltan {$minFaltantes} min).",
                                    'hora_servidor'            => $ahora->format('Y-m-d H:i:s'),
                                    'asistencia'               => $asistencia->load(['usuario.turnoRelacion', 'turno', 'huella']),
                                ];
                            }

                            return [
                                'ok'                       => true,
                                'accion'                   => 'confirmar_salida_temprana',
                                'requiere_confirmacion'    => true,
                                'hora_salida_esperada'     => $salidaEsperada->format('H:i'),
                                'minutos_faltantes_salida' => $minFaltantes,
                                'estatus'                  => $asistencia->estatus,
                                'minutos_retardo'          => $asistencia->minutos_retardo,
                                'mensaje'                  => "Aún faltan {$minFaltantes} min para tu hora de salida ({$salidaEsperada->format('H:i')}). ¿Deseas registrar tu salida antes de tiempo?",
                                'hora_servidor'            => $ahora->format('Y-m-d H:i:s'),
                                'asistencia'               => $asistencia->load(['usuario', 'turno', 'huella']),
                            ];
                        }
                    } catch (\Throwable $e) {
                        // Si el formato de hora del turno no es parseable, continuar sin bloquear salida
                    }
                }

                // Verificar también al checar salida si hubo un registro en auditoria_sellos anterior a la hora_entrada guardada
                $datosSalida = [
                    'hora_salida'        => $ahora,
                    'score_salida'       => $score,
                    'dispositivo_salida' => $dispositivo,
                ];

                // Sincronizar con el turno vigente del usuario en BD si cambió después de la entrada
                if ($turno && (int) $asistencia->turno_id !== (int) $turno->id) {
                    $datosSalida['turno_id'] = $turno->id;
                    $datosSalida['turno_nombre'] = $turnoNombre;
                    $datosSalida['hora_entrada_esperada'] = $turno->hora_entrada;
                    $datosSalida['hora_salida_esperada'] = $turno->hora_salida;
                    $retardoSync = $turno->calcularRetardoMinutos($horaEntrada, $fechaLaboral);
                    $datosSalida['minutos_retardo'] = $retardoSync;
                    $datosSalida['estatus'] = $retardoSync > 0 ? 'retardo' : 'a_tiempo';
                }

                $primerRegistroPrevio = $this->obtenerPrimerRegistroAuditoria(
                    $usuario->id,
                    $fechaLaboral,
                    $horaEntrada,
                    $ahora->timezoneName
                );
                if ($primerRegistroPrevio && $primerRegistroPrevio->lt($horaEntrada)) {
                    $entradaOriginalFmt = $horaEntrada->format('H:i:s');
                    $horaEntrada = $primerRegistroPrevio;
                    $nuevoRetardo = $turno
                        ? $turno->calcularRetardoMinutos($horaEntrada, $fechaLaboral)
                        : 0;
                    $nuevoEstatus = $nuevoRetardo > 0 ? 'retardo' : 'a_tiempo';
                    $notaAjuste = sprintf(
                        'Entrada ajustada al 1er registro en captura (%s); entrada previa %s.',
                        $horaEntrada->format('H:i:s'),
                        $entradaOriginalFmt
                    );
                    $obsActual = trim((string) ($asistencia->observaciones ?? ''));

                    $datosSalida['hora_entrada'] = $horaEntrada;
                    $datosSalida['minutos_retardo'] = $nuevoRetardo;
                    $datosSalida['estatus'] = $nuevoEstatus;
                    $datosSalida['observaciones'] = $obsActual !== '' ? ($obsActual . ' | ' . $notaAjuste) : $notaAjuste;
                }

                $minutosTrabajados = max(0, (int) $horaEntrada->diffInMinutes($ahora));
                $datosSalida['minutos_trabajados'] = $minutosTrabajados;

                $asistencia->update($datosSalida);

                return [
                    'ok'            => true,
                    'accion'        => 'salida',
                    'estatus'       => $asistencia->estatus,
                    'minutos_retardo' => $asistencia->minutos_retardo,
                    'minutos_trabajados' => $minutosTrabajados,
                    'mensaje'       => "Salida registrada correctamente ({$ahora->format('H:i:s')}). Tiempo laborado: {$asistencia->horas_trabajadas_texto}.",
                    'hora_servidor' => $ahora->format('Y-m-d H:i:s'),
                    'asistencia'    => $asistencia->fresh(['usuario', 'turno', 'huella']),
                ];
            }

            // 3) Ya completó entrada y salida en esta jornada laboral
            return [
                'ok'            => true,
                'accion'        => 'jornada_completa',
                'estatus'       => $asistencia->estatus,
                'minutos_retardo' => $asistencia->minutos_retardo,
                'minutos_trabajados' => $asistencia->minutos_trabajados,
                'mensaje'       => sprintf(
                    'Tu jornada del %s ya está completa (Entrada %s · Salida %s).',
                    $fechaLaboral,
                    $asistencia->hora_entrada->format('H:i'),
                    $asistencia->hora_salida->format('H:i')
                ),
                'hora_servidor' => $ahora->format('Y-m-d H:i:s'),
                'asistencia'    => $asistencia->load(['usuario', 'turno', 'huella']),
            ];
        });
    }

    /**
     * Busca el primer registro en auditoria_sellos del usuario dentro de la jornada laboral
     * que sea anterior al límite superior indicado (hora del chequeo o entrada previa).
     */
    private function obtenerPrimerRegistroAuditoria(
        int $userId,
        string $fechaLaboral,
        Carbon $limiteSuperior,
        string $tz
    ): ?Carbon {
        if (!Schema::hasTable('auditoria_sellos')) {
            return null;
        }

        try {
            $inicioJornada = Carbon::parse($fechaLaboral . ' 00:00:00', $tz)->format('Y-m-d H:i:s');
            $finLimite = $limiteSuperior->copy()->timezone($tz)->format('Y-m-d H:i:s');

            $primero = AuditoriaSellos::query()
                ->where('user_id', $userId)
                ->whereRaw('COALESCE(fecha_hora, created_at) >= ?', [$inicioJornada])
                ->whereRaw('COALESCE(fecha_hora, created_at) < ?', [$finLimite])
                ->orderByRaw('COALESCE(fecha_hora, created_at) ASC')
                ->selectRaw('COALESCE(fecha_hora, created_at) as primera_hora')
                ->value('primera_hora');

            if (empty($primero)) {
                return null;
            }

            $ts = Carbon::parse((string) $primero, $tz);
            return $ts->lt($limiteSuperior) ? $ts : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
