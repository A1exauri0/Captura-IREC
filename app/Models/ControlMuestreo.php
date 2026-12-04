<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ControlMuestreo extends Model
{
    protected $table = 'control_muestreos';

    protected $fillable = [
        'fecha_laboral',
        'turno',
        'tipo_documento',
        'regla',
        'universo',
        'muestra',
        'errores_permitidos',
        'revisados',
        'errores_detectados',
        'estado',
        'generado_por',
    ];

    protected $casts = [
        'universo'           => 'integer',
        'muestra'            => 'integer',
        'errores_permitidos' => 'integer',
        'revisados'          => 'integer',
        'errores_detectados' => 'integer',
    ];

    protected $appends = ['folio'];

    /**
     * Genera el folio operativo por día y turno: IREC-M-001 (Matutino), IREC-V-001 (Vespertino),
     * incrementando el consecutivo por cada día laboral distinto registrado en control_muestreos.
     */
    public function getFolioAttribute(): string
    {
        $turnoLower = mb_strtolower(trim((string) $this->turno), 'UTF-8');
        if (str_contains($turnoLower, 'matutino')) {
            $letra = 'M';
        } elseif (str_contains($turnoLower, 'vespertino')) {
            $letra = 'V';
        } else {
            $letra = mb_strtoupper(mb_substr($turnoLower ?: 'X', 0, 1, 'UTF-8'), 'UTF-8');
        }

        $fecha = (string) $this->fecha_laboral;
        $numeroDia = 1;
        if ($fecha !== '') {
            $fechasDistintas = self::query()
                ->select('fecha_laboral')
                ->distinct()
                ->orderBy('fecha_laboral', 'asc')
                ->pluck('fecha_laboral')
                ->values()
                ->all();
            $pos = array_search($fecha, $fechasDistintas, true);
            $numeroDia = ($pos !== false) ? ($pos + 1) : (count($fechasDistintas) + 1);
        }

        $baseFolio = sprintf('IREC-%s-%03d', $letra, $numeroDia);

        // Si existen múltiples muestreos para la misma fecha y turno, agregar sufijo consecutivo (-2, -3, ...)
        if ($fecha !== '' && $this->id) {
            $mismosIds = self::query()
                ->where('fecha_laboral', $fecha)
                ->whereRaw('LOWER(turno) = ?', [$turnoLower])
                ->orderBy('id', 'asc')
                ->pluck('id')
                ->all();
            $idxEnTurno = array_search((int) $this->id, array_map('intval', $mismosIds), true);
            if ($idxEnTurno !== false && $idxEnTurno > 0) {
                return $baseFolio . '-' . ($idxEnTurno + 1);
            }
        }

        return $baseFolio;
    }

    public function archivos()
    {
        return $this->hasMany(ArchivoMuestreo::class, 'control_muestreo_id');
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'generado_por');
    }
}
