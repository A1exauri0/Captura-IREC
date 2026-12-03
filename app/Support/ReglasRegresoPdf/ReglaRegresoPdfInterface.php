<?php

namespace App\Support\ReglasRegresoPdf;

interface ReglaRegresoPdfInterface
{
    /**
     * Identificador corto usado en --regla=... (ej. "auxiliar_sin_fracc").
     */
    public function clave(): string;

    /**
     * Descripción legible de la regla para --listar.
     */
    public function descripcion(): string;

    /**
     * Devuelve los registros de auditoria_sellos que cumplen esta regla para regresarse a captura.
     *
     * @param array<string, mixed> $opciones
     * @return array{afectados: array<int, object>, omitidos: int, etiqueta_omitidos: string}
     */
    public function obtenerCandidatos(array $opciones = []): array;
}
