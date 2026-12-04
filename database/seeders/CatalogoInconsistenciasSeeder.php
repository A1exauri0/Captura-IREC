<?php

namespace Database\Seeders;

use App\Models\CatalogoInconsistencia;
use Illuminate\Database\Seeder;

class CatalogoInconsistenciasSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            // Tipo: imagenes
            ['codigo' => 'P', 'tipo' => 'imagenes', 'motivo_rechazo' => 'POST-IT', 'accion_correctiva' => 'Retirar post-it y reescanear'],
            ['codigo' => 'HE', 'tipo' => 'imagenes', 'motivo_rechazo' => 'HOJA ENCIMADA', 'accion_correctiva' => 'Separar hojas y reescanear'],
            ['codigo' => 'SC', 'tipo' => 'imagenes', 'motivo_rechazo' => 'SIN CARÁTULAS', 'accion_correctiva' => 'Localizar carátulas y completar escaneo'],
            ['codigo' => 'SA', 'tipo' => 'imagenes', 'motivo_rechazo' => 'SIN ANEXOS', 'accion_correctiva' => 'Localizar anexos faltantes y completar'],
            ['codigo' => 'NL', 'tipo' => 'imagenes', 'motivo_rechazo' => 'NO LEGIBLES', 'accion_correctiva' => 'Solicitar reescaneo legible'],
            ['codigo' => 'HD', 'tipo' => 'imagenes', 'motivo_rechazo' => 'HOJAS DOBLADAS', 'accion_correctiva' => 'Desdoblar hojas y reescanear'],
            ['codigo' => 'AD', 'tipo' => 'imagenes', 'motivo_rechazo' => 'ARCHIVO DAÑADO', 'accion_correctiva' => 'Regenerar archivo PDF'],
            ['codigo' => 'SD', 'tipo' => 'imagenes', 'motivo_rechazo' => 'SIN DÚPLEX', 'accion_correctiva' => 'Reescanear en modo dúplex'],
            ['codigo' => 'SF', 'tipo' => 'imagenes', 'motivo_rechazo' => 'SIN FIRMA', 'accion_correctiva' => 'Verificar firma en libro físico'],
            ['codigo' => 'EE', 'tipo' => 'imagenes', 'motivo_rechazo' => 'ERROR DE ESCANEO (IMÁGENES DE LADO CON BORDES NEGROS)', 'accion_correctiva' => 'Reescanear y recortar bordes correctamente'],
            ['codigo' => 'RI', 'tipo' => 'imagenes', 'motivo_rechazo' => 'REGISTRO INCOMPLETO', 'accion_correctiva' => 'Completar escaneo del registro'],
            ['codigo' => 'OI', 'tipo' => 'imagenes', 'motivo_rechazo' => 'ORDEN INCORRECTO', 'accion_correctiva' => 'Reordenar páginas de PDF'],
            ['codigo' => 'HR', 'tipo' => 'imagenes', 'motivo_rechazo' => 'Hojas repetidas', 'accion_correctiva' => 'Revisar'],
            ['codigo' => 'EH', 'tipo' => 'imagenes', 'motivo_rechazo' => 'EXCESO DE HOJAS', 'accion_correctiva' => 'Remover hojas en exceso'],
            ['codigo' => 'SPCS', 'tipo' => 'imagenes', 'motivo_rechazo' => 'SELLO DE PRIMERA Y CUARTA SECCIÓN (1ERA Y 4TA)', 'accion_correctiva' => 'Revisar'],
            ['codigo' => 'ELH', 'tipo' => 'imagenes', 'motivo_rechazo' => 'ELIMINACION DE HOJAS', 'accion_correctiva' => 'Eliminar hojas del documento'],

            // Tipo: indexacion
            ['codigo' => 'EI', 'tipo' => 'indexacion', 'motivo_rechazo' => 'ERROR DE INDEXACIÓN', 'accion_correctiva' => 'Corregir captura / reindexar documento'],
            ['codigo' => 'II', 'tipo' => 'indexacion', 'motivo_rechazo' => 'IMPOSIBLE INDEXAR', 'accion_correctiva' => 'Revisar con supervisor para indexación'],
            ['codigo' => 'AC', 'tipo' => 'indexacion', 'motivo_rechazo' => 'ANEXO NO COINCIDE', 'accion_correctiva' => 'Verificar y corregir anexo correspondiente'],
            ['codigo' => 'NC', 'tipo' => 'indexacion', 'motivo_rechazo' => 'NO COINCIDEN ANEXO CON REGISTRO', 'accion_correctiva' => 'Cotejar anexo contra registro original'],
            ['codigo' => 'RS', 'tipo' => 'indexacion', 'motivo_rechazo' => 'REQUIERE SEPARADO', 'accion_correctiva' => 'Separar documentos en archivos individuales'],
            ['codigo' => 'SS', 'tipo' => 'indexacion', 'motivo_rechazo' => 'SIN SELLO', 'accion_correctiva' => 'Verificar sello en libro físico'],
            ['codigo' => 'DS', 'tipo' => 'indexacion', 'motivo_rechazo' => 'DOBLE SELLO', 'accion_correctiva' => 'Revisar sellos del documento'],
        ];

        foreach ($items as $item) {
            CatalogoInconsistencia::updateOrCreate(
                ['codigo' => $item['codigo']],
                [
                    'tipo' => $item['tipo'],
                    'motivo_rechazo' => $item['motivo_rechazo'],
                    'accion_correctiva' => $item['accion_correctiva'],
                    'activo' => true,
                ]
            );
        }

        // Desactivar NR (NO SE ROTÓ LA HOJA) para que ya no aparezca como opción elegible en captura
        CatalogoInconsistencia::where('codigo', 'NR')->update(['activo' => false]);
    }
}
