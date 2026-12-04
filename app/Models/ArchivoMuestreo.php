<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArchivoMuestreo extends Model
{
    public const USUARIOS_EXCLUIDOS_MUESTREO = [10];

    protected $table = 'archivos_muestreos';

    protected static function booted(): void
    {
        static::addGlobalScope('excluir_usuarios_muestreo', function ($query) {
            $ids = self::USUARIOS_EXCLUIDOS_MUESTREO;
            if (empty($ids)) {
                return;
            }
            $table = $query->getModel()->getTable();
            $query->where(function ($q) use ($table, $ids) {
                $q->whereNull("{$table}.capturista_id")
                  ->orWhereNotIn("{$table}.capturista_id", $ids);
            })->where(function ($q) use ($table, $ids) {
                $q->whereNull("{$table}.calidad_user_id")
                  ->orWhereNotIn("{$table}.calidad_user_id", $ids);
            });
        });
    }

    protected $fillable = [
        'control_muestreo_id',
        'auditoria_sello_id',
        'indice_pdf_id',
        'delegacion_id',
        'ruta_origen',
        'archivo_original',
        'archivo_capturado',
        'archivo_muestreo',
        'accion_muestreo',
        'paginas',
        'hash',
        'capturista_id',
        'calidad_user_id',
        'estado',
        'es_correcto',
        'error_valido',
        'comentario_error_valido',
        'error_valido_por',
        'detalles',
        'tomado_en',
        'completado_en',
    ];

    protected $casts = [
        'paginas'       => 'integer',
        'es_correcto'   => 'boolean',
        'error_valido'  => 'boolean',
        'tomado_en'     => 'datetime',
        'completado_en' => 'datetime',
    ];

    public function controlMuestreo()
    {
        return $this->belongsTo(ControlMuestreo::class, 'control_muestreo_id');
    }

    public function auditoriaSello()
    {
        return $this->belongsTo(AuditoriaSellos::class, 'auditoria_sello_id');
    }

    public function capturista()
    {
        return $this->belongsTo(User::class, 'capturista_id');
    }

    public function revisorCalidad()
    {
        return $this->belongsTo(User::class, 'calidad_user_id');
    }

    public function validadorSuperior()
    {
        return $this->belongsTo(User::class, 'error_valido_por');
    }

    public function delegacion()
    {
        return $this->belongsTo(Delegaciones::class, 'delegacion_id');
    }
}
