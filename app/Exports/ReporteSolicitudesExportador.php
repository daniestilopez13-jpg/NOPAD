<?php

namespace App\Exports;

use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Escribe el reporte de solicitudes en .xlsx (openspout) o en PDF (dompdf).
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
     * Escribe el reporte en PDF (hoja carta horizontal) en el destino.
     *
     * @param  iterable<int, list<int|string|null>>  $filas
     * @param  list<string>  $encabezados
     * @param  array{total: int, por_estado: array<string, int>, por_residuo: array<string, int>, por_upz: array<string, int>, promedio_calificacion: ?float}  $resumen
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     * @param  string  $destino  ruta del archivo o php://output.
     */
    public function escribirPdf(iterable $filas, array $encabezados, array $resumen, array $filtros, string $destino): void
    {
        $pdf = Pdf::loadHTML($this->htmlPdf($filas, $encabezados, $resumen, $filtros))
            ->setPaper('letter', 'landscape')
            ->setOption(['default_font' => 'DejaVu Sans', 'enable_font_subsetting' => true]);

        file_put_contents($destino, $pdf->output());
    }

    /**
     * HTML del PDF. dompdf arma todo el documento en memoria, así que solo
     * se toman las primeras config('nopad.reporte_pdf_max_filas') filas; si
     * hay más, el documento lo avisa y remite al Excel.
     *
     * @param  iterable<int, list<int|string|null>>  $filas
     * @param  list<string>  $encabezados
     * @param  array{total: int, por_estado: array<string, int>, por_residuo: array<string, int>, por_upz: array<string, int>, promedio_calificacion: ?float}  $resumen
     * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
     */
    public function htmlPdf(iterable $filas, array $encabezados, array $resumen, array $filtros): string
    {
        $maximo = (int) config('nopad.reporte_pdf_max_filas');
        $incluidas = [];
        $recortado = false;

        foreach ($filas as $fila) {
            // Si llega una fila cuando ya hay $maximo, quedan más: se marca el recorte y se deja de leer.
            if (count($incluidas) === $maximo) {
                $recortado = true;

                break;
            }

            $incluidas[] = $fila;
        }

        return view('reportes.pdf', [
            'filas' => $incluidas,
            'encabezados' => $encabezados,
            'resumen' => $resumen,
            'filtros' => $filtros,
            'recortado' => $recortado,
            'maximo' => $maximo,
        ])->render();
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
