<?php

namespace App\Support\ReglasRegresoPdf\Reglas;

use App\Support\ReglasRegresoPdf\ReglaRegresoPdfInterface;
use Illuminate\Support\Facades\DB;

class AuxiliarSinFraccionamientoRegla implements ReglaRegresoPdfInterface
{
    public function clave(): string
    {
        return 'auxiliar_sin_fracc';
    }

    public function descripcion(): string
    {
        return 'Original con AUXILIAR en Tomo (bloque 4) cuyo archivo_nuevo quedó sin fraccionamiento (vacío o numérico como 00/05 en bloque 6).';
    }

    public function obtenerCandidatos(array $opciones = []): array
    {
        $todasAcciones = !empty($opciones['todas_acciones']);

        $query = DB::table('auditoria_sellos')
            ->whereRaw("UPPER(COALESCE(archivo_original, '')) LIKE '%\\_AUXILIAR\\_%'")
            ->orderBy('id', 'asc');

        if (!$todasAcciones) {
            $query->whereIn(DB::raw("LOWER(COALESCE(accion, ''))"), ['validado', 'validar', 'renombrado', 'renombrar']);
        }

        $candidatos = $query->get(['id', 'indice_pdf_id', 'accion', 'archivo_original', 'archivo_nuevo']);

        $afectados = [];
        $omitidosConFracc = 0;

        foreach ($candidatos as $row) {
            $orig = trim((string) ($row->archivo_original ?? ''));
            $nuevo = trim((string) ($row->archivo_nuevo ?? ''));

            if (!$this->tieneTomoAuxiliar($orig)) {
                continue;
            }

            if (!$this->sinFraccionamiento($nuevo)) {
                $omitidosConFracc++;
                continue;
            }

            $afectados[] = $row;
        }

        return [
            'afectados'         => $afectados,
            'omitidos'          => $omitidosConFracc,
            'etiqueta_omitidos' => 'sí tienen fraccionamiento',
        ];
    }

    private function tieneTomoAuxiliar(string $nombre): bool
    {
        $sinExt = preg_replace('/\.pdf$/i', '', trim($nombre));
        $partes = explode('_', str_replace('-', '_', $sinExt));
        return isset($partes[3]) && strtoupper(trim($partes[3])) === 'AUXILIAR';
    }

    private function sinFraccionamiento(string $nombreNuevo): bool
    {
        $sinExt = preg_replace('/\.pdf$/i', '', trim($nombreNuevo));
        if ($sinExt === '') {
            return true;
        }
        $partes = explode('_', str_replace('-', '_', $sinExt));
        $n = count($partes);
        if ($n < 9) {
            return true;
        }

        $fraccSegs = array_slice($partes, 5, $n - 8);
        $fracc = strtoupper(trim(implode('_', $fraccSegs)));

        return $fracc === '' || (bool) preg_match('/^\d+$/', $fracc);
    }
}
