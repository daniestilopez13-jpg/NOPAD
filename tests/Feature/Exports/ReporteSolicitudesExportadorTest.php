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

/**
 * Ruta del archivo temporal de la prueba en curso. Con $nuevo = true crea uno
 * nuevo (lo hace beforeEach); afterEach lo borra.
 */
function rxArchivo(bool $nuevo = false): string
{
    static $archivo = '';

    if ($nuevo) {
        $archivo = tempnam(sys_get_temp_dir(), 'reporte');
    }

    return $archivo;
}

beforeEach(function () {
    rxArchivo(nuevo: true);
});

afterEach(function () {
    @unlink(rxArchivo());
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
        rxArchivo(),
    );

    expect(rxLeerXlsx(rxArchivo()))->toBe([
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

    (new ReporteSolicitudesExportador)->escribirXlsx($filas, ['N.º', 'Texto'], rxArchivo());

    expect(rxLeerXlsx(rxArchivo())['Solicitudes'])->toHaveCount(3);
});

test('sin filas deja solo los encabezados', function () {
    (new ReporteSolicitudesExportador)->escribirXlsx([], ['N.º', 'Texto'], rxArchivo());

    expect(rxLeerXlsx(rxArchivo())['Solicitudes'])->toBe([['N.º', 'Texto']]);
});

test('un texto que empieza como fórmula se guarda como texto con apóstrofo', function (string $texto) {
    (new ReporteSolicitudesExportador)->escribirXlsx([[1, $texto]], ['N.º', 'Dirección'], rxArchivo());

    expect(rxLeerXlsx(rxArchivo())['Solicitudes'][1])->toBe([1, "'".$texto]);
})->with([
    'igual' => '=HYPERLINK("http://malo.test","clic")',
    'más' => '+57 300 000 0000',
    'menos' => '-1+1',
    'arroba' => '@SUMA(A1)',
]);

// ---------------------------------------------------------------------------
// PDF
// ---------------------------------------------------------------------------

/** Datos de la portada del PDF: resumen y filtros como los da ReporteService. */
function rxResumen(int $total): array
{
    return [
        'total' => $total,
        'por_estado' => ['pendiente' => 0, 'cerrada' => $total],
        'por_residuo' => ['Ordinarios' => $total],
        'por_upz' => ['Pardo Rubio' => $total],
        'promedio_calificacion' => 4.5,
    ];
}

function rxFiltros(): array
{
    return ['estado' => 'cerrada', 'desde' => '2026-12-01', 'hasta' => '2026-12-04'];
}

test('el HTML del PDF trae el periodo, el resumen y las filas con DejaVu Sans', function () {
    $html = (new ReporteSolicitudesExportador)->htmlPdf(
        [[5, '01/12/2026', 'Calle 60 # 5-10', 'Peñalosa Núñez', null]],
        ['N.º de solicitud', 'Fecha', 'Dirección', 'Ciudadano', 'Calificación'],
        rxResumen(1),
        rxFiltros(),
    );

    expect($html)
        ->toContain('DejaVu Sans')
        ->toContain('Reporte de solicitudes')
        ->toContain('Del 01/12/2026 al 04/12/2026, estado cerrada')
        ->toContain('Total de solicitudes: 1')
        ->toContain('4,50 de 5')
        ->toContain('<th>Dirección</th>')
        ->toContain('<td>Calle 60 # 5-10</td>')
        ->toContain('<td>Peñalosa Núñez</td>')
        ->toContain('<td>—</td>')
        ->not->toContain('Se muestran las primeras');
});

test('el PDF tiene un máximo de filas y avisa que el resto está en el Excel', function () {
    config(['nopad.reporte_pdf_max_filas' => 2]);

    $html = (new ReporteSolicitudesExportador)->htmlPdf(
        LazyCollection::make([[1, 'Uno'], [2, 'Dos'], [3, 'Tres']]),
        ['N.º', 'Texto'],
        rxResumen(3),
        rxFiltros(),
    );

    expect($html)
        ->toContain('Se muestran las primeras 2 de 3 solicitudes. Descarga el Excel para verlas todas.')
        ->toContain('<td>Dos</td>')
        ->not->toContain('<td>Tres</td>');
});

test('escribe un archivo PDF en el destino', function () {
    (new ReporteSolicitudesExportador)->escribirPdf(
        [[5, 'Peñalosa']],
        ['N.º', 'Ciudadano'],
        rxResumen(1),
        rxFiltros(),
        rxArchivo(),
    );

    expect(file_get_contents(rxArchivo(), length: 5))->toBe('%PDF-');
});

test('un texto que empieza por = + - @ sale tal cual en el PDF, como texto', function (string $texto) {
    $exportador = new ReporteSolicitudesExportador;

    expect($exportador->htmlPdf([[1, $texto]], ['N.º', 'Dirección'], rxResumen(1), rxFiltros()))
        ->toContain('<td>'.e($texto).'</td>');

    $exportador->escribirPdf([[1, $texto]], ['N.º', 'Dirección'], rxResumen(1), rxFiltros(), rxArchivo());

    expect(file_get_contents(rxArchivo(), length: 5))->toBe('%PDF-');
})->with([
    'igual' => '=HYPERLINK("http://malo.test","clic")',
    'más' => '+57 300 000 0000',
    'menos' => '-1+1',
    'arroba' => '@SUMA(A1)',
]);
