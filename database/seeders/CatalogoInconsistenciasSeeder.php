<?php

namespace Database\Seeders;

use App\Models\CatalogoInconsistencia;
use Illuminate\Database\Seeder;

class CatalogoInconsistenciasSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['codigo' => 'P',  'motivo_rechazo' => 'POST-IT', 'accion_correctiva' => 'Retirar post-it y reescanear'],
            ['codigo' => 'HE', 'motivo_rechazo' => 'HOJA ENCIMADA', 'accion_correctiva' => 'Separar hojas y reescanear'],
            ['codigo' => 'SC', 'motivo_rechazo' => 'SIN CARÁTULAS', 'accion_correctiva' => 'Localizar carátulas y completar escaneo'],
            ['codigo' => 'SA', 'motivo_rechazo' => 'SIN ANEXOS', 'accion_correctiva' => 'Localizar anexos faltantes y completar'],
            ['codigo' => 'NL', 'motivo_rechazo' => 'NO LEGIBLES', 'accion_correctiva' => 'Solicitar reescaneo legible'],
            ['codigo' => 'HD', 'motivo_rechazo' => 'HOJAS DOBLADAS', 'accion_correctiva' => 'Desdoblar hojas y reescanear'],
            ['codigo' => 'AD', 'motivo_rechazo' => 'ARCHIVO DAÑADO', 'accion_correctiva' => 'Regenerar archivo PDF'],
            ['codigo' => 'SD', 'motivo_rechazo' => 'SIN DÚPLEX', 'accion_correctiva' => 'Reescanear en modo dúplex'],
            ['codigo' => 'SF', 'motivo_rechazo' => 'SIN FIRMA', 'accion_correctiva' => 'Verificar firma en libro físico'],
            ['codigo' => 'AC', 'motivo_rechazo' => 'ANEXO NO COINCIDE', 'accion_correctiva' => 'Verificar y corregir anexo correspondiente'],
            ['codigo' => 'EE', 'motivo_rechazo' => 'ERROR DE ESCANEO (IMÁGENES DE LADO CON BORDES NEGROS)', 'accion_correctiva' => 'Reescanear y recortar bordes correctamente'],
            ['codigo' => 'NC', 'motivo_rechazo' => 'NO COINCIDEN ANEXO CON REGISTRO', 'accion_correctiva' => 'Cotejar anexo contra registro original'],
            ['codigo' => 'RI', 'motivo_rechazo' => 'REGISTRO INCOMPLETO', 'accion_correctiva' => 'Completar escaneo del registro'],
            ['codigo' => 'II', 'motivo_rechazo' => 'IMPOSIBLE INDEXAR', 'accion_correctiva' => 'Revisar con supervisor para indexación'],
            ['codigo' => 'RS', 'motivo_rechazo' => 'REQUIERE SEPARADO', 'accion_correctiva' => 'Separar documentos en archivos individuales'],
            ['codigo' => 'SS', 'motivo_rechazo' => 'SIN SELLO', 'accion_correctiva' => 'Verificar sello en libro físico'],
        ];

        foreach ($items as $item) {
            CatalogoInconsistencia::updateOrCreate(
                ['codigo' => $item['codigo']],
                [
                    'motivo_rechazo'    => $item['motivo_rechazo'],
                    'accion_correctiva' => $item['accion_correctiva'],
                    'activo'            => true,
                ]
            );
        }
    }
}
