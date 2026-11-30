<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SolicitudRotacion extends Model
{
    protected $table = 'solicitudes_rotacion';

    protected $fillable = [
        'indice_pdf_id',
        'delegacion_id',
        'archivo_original',
        'ruta_origen',
        'hash_anterior',
        'hash_nuevo',
        'pagina',
        'grados',
        'total_paginas',
        'total_pdfs_grupo',
        'archivos_grupo',
        'estado',
        'solicitado_por',
        'procesado_por',
        'procesado_en',
        'observaciones',
    ];

    protected $casts = [
        'archivos_grupo' => 'array',
        'procesado_en'   => 'datetime',
    ];

    public function delegacion()
    {
        return $this->belongsTo(Delegaciones::class, 'delegacion_id');
    }

    public function solicitante()
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }

    public function procesador()
    {
        return $this->belongsTo(User::class, 'procesado_por');
    }
}
