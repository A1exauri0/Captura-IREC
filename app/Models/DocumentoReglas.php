<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoReglas extends Model
{
    protected $table = 'documento_reglas';

    protected $fillable = [
        'titulo',
        'version',
        'archivo_path',
        'nombre_original',
        'notas_version',
        'subido_por',
        'activo',
    ];

    protected $casts = [
        'version' => 'integer',
        'activo'  => 'boolean',
    ];

    public function subidoPor()
    {
        return $this->belongsTo(User::class, 'subido_por');
    }

    public function aceptaciones()
    {
        return $this->hasMany(DocumentoReglaAceptacion::class, 'documento_regla_id');
    }

    public static function vigente(): ?self
    {
        return self::where('activo', true)
            ->orderByDesc('version')
            ->first();
    }
}
