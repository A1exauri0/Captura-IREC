<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReporteError extends Model
{
    protected $table = 'reportes_errores';

    protected $fillable = [
        'user_id',
        'delegacion_id',
        'tipo_error',
        'descripcion',
        'error_tecnico',
        'url_actual',
        'estado',
        'atendido_por',
        'atendido_en',
        'notas_admin',
    ];

    protected $casts = [
        'atendido_en' => 'datetime',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function delegacion()
    {
        return $this->belongsTo(Delegaciones::class, 'delegacion_id');
    }

    public function atendidoPor()
    {
        return $this->belongsTo(User::class, 'atendido_por');
    }
}
