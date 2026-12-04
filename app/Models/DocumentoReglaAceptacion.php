<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoReglaAceptacion extends Model
{
    protected $table = 'documento_regla_aceptaciones';

    protected $fillable = [
        'documento_regla_id',
        'user_id',
        'version',
        'aceptado_en',
        'ip',
    ];

    protected $casts = [
        'version'     => 'integer',
        'aceptado_en' => 'datetime',
    ];

    public function documento()
    {
        return $this->belongsTo(DocumentoReglas::class, 'documento_regla_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
