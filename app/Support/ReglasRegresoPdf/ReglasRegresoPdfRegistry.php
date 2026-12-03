<?php

namespace App\Support\ReglasRegresoPdf;

use App\Support\ReglasRegresoPdf\Reglas\AuxiliarSinFraccionamientoRegla;

class ReglasRegresoPdfRegistry
{
    /**
     * Lista de clases de reglas registradas.
     * Para agregar una nueva regla en el futuro, crea su clase en Reglas/ y añádela aquí.
     *
     * @var array<int, class-string<ReglaRegresoPdfInterface>>
     */
    private array $clasesReglas = [
        AuxiliarSinFraccionamientoRegla::class,
    ];

    /**
     * Devuelve todas las reglas instanciadas indexadas por su clave.
     *
     * @return array<string, ReglaRegresoPdfInterface>
     */
    public function todas(): array
    {
        $mapa = [];
        foreach ($this->clasesReglas as $clase) {
            /** @var ReglaRegresoPdfInterface $instancia */
            $instancia = app($clase);
            $mapa[$instancia->clave()] = $instancia;
        }
        return $mapa;
    }

    /**
     * Busca una regla por su clave exacta (insensible a mayúsculas/espacios).
     */
    public function obtener(string $clave): ?ReglaRegresoPdfInterface
    {
        $norm = strtolower(trim($clave));
        return $this->todas()[$norm] ?? null;
    }
}
