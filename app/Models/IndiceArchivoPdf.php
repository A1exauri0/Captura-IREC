<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IndiceArchivoPdf extends Model
{
    protected $table = 'indice_archivos_pdfs';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'id',
        'hash',
        'delegacion',
        'paginas',
        'ruta',
        'nombre',
        'tipo',
        'clasificacion',
        'observaciones',
        'trabajado',
        'cacheado',
        'para_trabajar',
        'trabajado_en',
        'trabajado_por',
        'asignado_a',
        'asignado_en',
    ];

    protected $casts = [
        'id'               => 'integer',
        'paginas'          => 'integer',
        'trabajado'        => 'boolean',
        'cacheado'         => 'boolean',
        'para_trabajar'    => 'boolean',
        'trabajado_en'     => 'datetime',
        'trabajado_por'    => 'integer',
        'asignado_a'       => 'integer',
        'asignado_en'      => 'datetime',
        'sin_datos_nombre' => 'integer',
        'anio_nombre'      => 'integer',
    ];
}
