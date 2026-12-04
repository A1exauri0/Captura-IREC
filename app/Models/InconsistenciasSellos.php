<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InconsistenciasSellos extends Model
{
    use HasFactory;

    protected $table = 'inconsistencias_sellos';

    protected $fillable = [
        'auditoria_sello_id',
        'codigo',
        'tipo',
        'estado',
        'comentario',
    ];

    public function auditoriaSello()
    {
        return $this->belongsTo(AuditoriaSellos::class, 'auditoria_sello_id');
    }

    public function catalogo()
    {
        return $this->belongsTo(CatalogoInconsistencia::class, 'codigo', 'codigo');
    }
}
