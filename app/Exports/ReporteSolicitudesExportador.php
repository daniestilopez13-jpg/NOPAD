<?php

namespace App\Exports;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Escribe el reporte de solicitudes en un archivo .xlsx (openspout).
 *
 * Solo escribe el archivo en el destino que se le indique (una ruta o
 * php://output). No consulta la base de datos ni arma respuestas HTTP: las
 * filas las da ReporteService y la descarga la arma el controller.
 */
class ReporteSolicitudesExportador
{
    /** Nombre de la hoja del libro. */
    private const HOJA = 'Solicitudes';

    /** Primeros caracteres con los que Excel trataría un texto como fórmula. */
    private const INICIO_FORMULA = ['=', '+', '-', '@'];

    /**
     * Escribe los encabezados (en negrita) y luego las filas, una a una, sin
     * cargarlas todas en memoria.
     *
     * @param  iterable<int, list<int|string|null>>  $filas
     * @param  list<string>  $encabezados
     * @param  string  $destino  ruta del archivo o php://output.
     */
    public function escribirXlsx(iterable $filas, array $encabezados, string $destino): void
    {
        $libro = new Writer;
        $libro->openToFile($destino);

        try {
            $libro->getCurrentSheet()->setName(self::HOJA);
            $libro->addRow(Row::fromValuesWithStyle($encabezados, (new Style)->withFontBold(true)));

            foreach ($filas as $fila) {
                $libro->addRow(Row::fromValues(array_map(fn (int|string|null $valor): int|string => $this->celda($valor), $fila)));
            }
        } finally {
            $libro->close();
        }
    }

    /**
     * Valor de una celda: lo vacío queda en blanco y un texto que empieza como
     * fórmula lleva un apóstrofo delante para que Excel lo muestre como texto.
     */
    private function celda(int|string|null $valor): int|string
    {
        if ($valor === null) {
            return '';
        }

        if (is_string($valor) && $valor !== '' && in_array($valor[0], self::INICIO_FORMULA, true)) {
            return "'".$valor;
        }

        return $valor;
    }
}
