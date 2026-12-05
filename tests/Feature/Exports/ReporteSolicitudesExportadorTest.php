<?php

/*
|--------------------------------------------------------------------------
| Pruebas de ReporteSolicitudesExportador (archivo .xlsx del reporte)
|--------------------------------------------------------------------------
|
| No usan la base de datos: escriben el archivo en una carpeta temporal y lo
| vuelven a abrir con el lector de openspout para revisar su contenido.
|
|   php artisan test --filter=ReporteSolicitudesExportadorTest
|
*/

use App\Exports\ReporteSolicitudesExportador;
use Illuminate\Support\LazyCollection;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function () {
    $this->archivo = tempnam(sys_get_temp_dir(), 'reporte');
});

afterEach(function () {
    @unlink($this->archivo);
});

/**
 * Hojas del archivo: nombre de la hoja => filas (cada fila, lista de valores).
 *
 * @return array<string, list<list<mixed>>>
 */
function rxLeerXlsx(string $archivo): array
{
    $lector = new Reader;
    $lector->open($archivo);

    $hojas = [];
    foreach ($lector->getSheetIterator() as $hoja) {
        foreach ($hoja->getRowIterator() as $fila) {
            $hojas[$hoja->getName()][] = $fila->toArray();
        }
    }

    $lector->close();

    return $hojas;
}

test('escribe los encabezados y una fila por solicitud en la hoja Solicitudes', function () {
    (new ReporteSolicitudesExportador)->escribirXlsx(
        [
            [5, '01/12/2026', '08:30', 'Luis Reportero', 'Cerrada', 4],
            [6, '02/12/2026', '09:15', 'Ana Prueba', 'Pendiente', null],
        ],
        ['N.º de solicitud', 'Fecha', 'Hora', 'Ciudadano', 'Estado', 'Calificación'],
        $this->archivo,
    );

    expect(rxLeerXlsx($this->archivo))->toBe([
        'Solicitudes' => [
            ['N.º de solicitud', 'Fecha', 'Hora', 'Ciudadano', 'Estado', 'Calificación'],
            [5, '01/12/2026', '08:30', 'Luis Reportero', 'Cerrada', 4],
            [6, '02/12/2026', '09:15', 'Ana Prueba', 'Pendiente', ''],
        ],
    ]);
});

test('acepta filas que llegan una a una (LazyCollection)', function () {
    $filas = LazyCollection::make(function () {
        yield [1, 'Uno'];
        yield [2, 'Dos'];
    });

    (new ReporteSolicitudesExportador)->escribirXlsx($filas, ['N.º', 'Texto'], $this->archivo);

    expect(rxLeerXlsx($this->archivo)['Solicitudes'])->toHaveCount(3);
});

test('sin filas deja solo los encabezados', function () {
    (new ReporteSolicitudesExportador)->escribirXlsx([], ['N.º', 'Texto'], $this->archivo);

    expect(rxLeerXlsx($this->archivo)['Solicitudes'])->toBe([['N.º', 'Texto']]);
});

test('un texto que empieza como fórmula se guarda como texto con apóstrofo', function (string $texto) {
    (new ReporteSolicitudesExportador)->escribirXlsx([[1, $texto]], ['N.º', 'Dirección'], $this->archivo);

    expect(rxLeerXlsx($this->archivo)['Solicitudes'][1])->toBe([1, "'".$texto]);
})->with([
    'igual' => '=HYPERLINK("http://malo.test","clic")',
    'más' => '+57 300 000 0000',
    'menos' => '-1+1',
    'arroba' => '@SUMA(A1)',
]);
