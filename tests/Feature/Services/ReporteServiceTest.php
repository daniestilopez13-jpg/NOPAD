<?php

/*
|--------------------------------------------------------------------------
| Pruebas del ReporteService (módulo 5b, reporte de solicitudes)
|--------------------------------------------------------------------------
|
| No usan MySQL: los repositorios se reemplazan por mocks.
|
| El reloj se congela en 2026-12-04 10:00:00 para que el rango por defecto
| (primer día del mes a hoy) sea predecible.
|
|   php artisan test --filter=ReporteServiceTest
|
*/

use App\Models\CalificacionServicio;
use App\Models\Ciudadano;
use App\Models\EmpresaRecolectora;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Models\Tramite;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Services\ReporteService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

beforeEach(function () {
    Carbon::setTestNow('2026-12-04 10:00:00');

    config([
        'nopad.reporte_max_dias' => 366,
        'nopad.reporte_por_pagina' => 20,
        'nopad.upz_chapinero' => ['El Refugio', 'San Isidro-Patios', 'Pardo Rubio', 'Chicó Lago', 'Chapinero'],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

function rsServicio(
    (SolicitudRepositoryInterface&MockInterface)|null $solicitudes = null,
    (ResiduoRepositoryInterface&MockInterface)|null $residuos = null,
): ReporteService {
    return new ReporteService(
        $solicitudes ?? Mockery::mock(SolicitudRepositoryInterface::class),
        $residuos ?? Mockery::mock(ResiduoRepositoryInterface::class),
    );
}

/**
 * @return array{estado: ?string, desde: string, hasta: string}
 */
function rsFiltros(?string $estado = null): array
{
    return ['estado' => $estado, 'desde' => '2026-12-01', 'hasta' => '2026-12-04'];
}

/** Repositorio de residuos con Ordinarios (1) y Especiales (2); all() una sola vez. */
function rsResiduos(): MockInterface
{
    $residuos = Mockery::mock(ResiduoRepositoryInterface::class);
    $residuos->shouldReceive('all')->once()->andReturn(new Collection([
        (new Residuo)->forceFill(['id_tipo_residuo' => 1, 'nombre_tipo_residuo' => 'Ordinarios']),
        (new Residuo)->forceFill(['id_tipo_residuo' => 2, 'nombre_tipo_residuo' => 'Especiales']),
    ]));

    return $residuos;
}

/**
 * Repositorio de solicitudes que responde los conteos del resumen.
 *
 * @param  array<int|string, int>  $porEstado
 * @param  array<int|string, int>  $porResiduo
 * @param  array<int|string, int>  $porUpz
 */
function rsSolicitudesConConteos(array $porEstado, array $porResiduo, array $porUpz, ?float $promedio): MockInterface
{
    $filtros = rsFiltros();
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('contarPor')->with('estado_solicitud', $filtros)->andReturn($porEstado);
    $solicitudes->shouldReceive('contarPor')->with('id_residuo', $filtros)->andReturn($porResiduo);
    $solicitudes->shouldReceive('contarPor')->with('upz', $filtros)->andReturn($porUpz);
    $solicitudes->shouldReceive('promedioCalificacion')->with($filtros)->andReturn($promedio);

    return $solicitudes;
}

/**
 * Solicitud en memoria con las relaciones que carga el repositorio del reporte.
 *
 * @param  list<array{empresa: string, estado: string}>  $tramites  en orden de id_tramite.
 */
function rsSolicitud(array $tramites = [], ?int $puntuacion = null, ?string $upz = 'Chapinero', ?string $fechaCierre = null): Solicitud
{
    $solicitud = (new Solicitud)->forceFill([
        'id_solicitud' => 9,
        'id_ciudadano' => 98,
        'id_residuo' => 1,
        'fecha_reporte' => '2026-12-03',
        'hora_reporte' => '09:05:00',
        'direccion' => 'Calle 60 # 7-20',
        'upz' => $upz,
        'fecha_cierre' => $fechaCierre,
        'prioridad' => 'media',
        'estado_solicitud' => 'en_proceso',
    ]);

    $solicitud->setRelation('ciudadano', (new Ciudadano)->forceFill([
        'id_ciudadano' => 98,
        'nombre_ciudadano' => 'Ana',
        'apellido_ciudadano' => 'Pérez',
    ]));
    $solicitud->setRelation('residuo', (new Residuo)->forceFill(['id_tipo_residuo' => 1, 'nombre_tipo_residuo' => 'Ordinarios']));
    $solicitud->setRelation('tramites', new Collection(array_map(function (array $datos): Tramite {
        $tramite = (new Tramite)->forceFill(['estado_tramite' => $datos['estado']]);
        $tramite->setRelation('empresa', (new EmpresaRecolectora)->forceFill(['nombre' => $datos['empresa']]));

        return $tramite;
    }, $tramites)));
    $solicitud->setRelation('calificacion', $puntuacion === null
        ? null
        : (new CalificacionServicio)->forceFill(['puntuacion' => $puntuacion]));

    return $solicitud;
}

/**
 * Errores de validación que lanza la llamada, o [] si no lanza.
 *
 * @return array<string, list<string>>
 */
function rsErrores(callable $llamada): array
{
    try {
        $llamada();
    } catch (ValidationException $excepcion) {
        return $excepcion->errors();
    }

    return [];
}

// ---------------------------------------------------------------------------
// filtros()
// ---------------------------------------------------------------------------

test('sin fechas, el rango va del primer día del mes a hoy', function () {
    expect(rsServicio()->filtros([]))
        ->toBe(['estado' => null, 'desde' => '2026-12-01', 'hasta' => '2026-12-04']);
});

test('con solo la fecha final, el rango empieza el primer día de ese mes', function () {
    expect(rsServicio()->filtros(['hasta' => '2026-10-15']))
        ->toBe(['estado' => null, 'desde' => '2026-10-01', 'hasta' => '2026-10-15']);
});

test('con solo la fecha inicial, el rango termina hoy', function () {
    expect(rsServicio()->filtros(['desde' => '2026-11-20']))
        ->toBe(['estado' => null, 'desde' => '2026-11-20', 'hasta' => '2026-12-04']);
});

test('un estado vacío se toma como todos y uno válido se conserva', function () {
    $servicio = rsServicio();

    expect($servicio->filtros(['estado' => ''])['estado'])->toBeNull()
        ->and($servicio->filtros(['estado' => 'cerrada'])['estado'])->toBe('cerrada');
});

test('el rango puede tener hasta 366 días contando los dos extremos', function (string $hasta, array $erroresEsperados) {
    $errores = rsErrores(fn () => rsServicio()->filtros(['desde' => '2025-12-04', 'hasta' => $hasta]));

    expect($errores)->toBe($erroresEsperados);
})->with([
    '366 días' => ['2026-12-04', []],
    '367 días' => ['2026-12-05', ['hasta' => ['El rango del reporte no puede superar 366 días.']]],
]);

test('una fecha final anterior a la inicial no se acepta', function () {
    $errores = rsErrores(fn () => rsServicio()->filtros(['desde' => '2026-12-04', 'hasta' => '2026-12-01']));

    expect($errores)->toBe(['hasta' => ['La fecha final debe ser igual o posterior a la inicial.']]);
});

// ---------------------------------------------------------------------------
// resumen()
// ---------------------------------------------------------------------------

test('el resumen traduce los residuos a nombres y completa con ceros en el orden de config', function () {
    $solicitudes = rsSolicitudesConConteos(
        porEstado: ['cerrada' => 2, 'en_proceso' => 1, 'pendiente' => 3],
        porResiduo: [1 => 5, 2 => 1],
        porUpz: ['' => 1, 'Chapinero' => 4, 'Pardo Rubio' => 1],
        promedio: 4.33,
    );

    expect(rsServicio($solicitudes, rsResiduos())->resumen(rsFiltros()))->toBe([
        'total' => 6,
        'por_estado' => ['pendiente' => 3, 'en proceso' => 1, 'atendida' => 0, 'cerrada' => 2, 'cancelada' => 0],
        'por_residuo' => ['Ordinarios' => 5, 'Especiales' => 1],
        'por_upz' => ['El Refugio' => 0, 'San Isidro-Patios' => 0, 'Pardo Rubio' => 1, 'Chicó Lago' => 0, 'Chapinero' => 4, 'Sin UPZ' => 1],
        'promedio_calificacion' => 4.33,
    ]);
});

test('el resumen conserva un residuo desconocido y una UPZ que no está en la lista', function () {
    $solicitudes = rsSolicitudesConConteos(
        porEstado: ['pendiente' => 2],
        porResiduo: [1 => 1, 9 => 1],
        porUpz: ['Chapinero' => 1, 'Usaquén' => 1],
        promedio: null,
    );

    $resumen = rsServicio($solicitudes, rsResiduos())->resumen(rsFiltros());

    expect($resumen['por_residuo'])->toBe(['Ordinarios' => 1, 'Especiales' => 0, 'Residuo #9' => 1])
        ->and($resumen['por_upz'])->toBe([
            'El Refugio' => 0, 'San Isidro-Patios' => 0, 'Pardo Rubio' => 0, 'Chicó Lago' => 0, 'Chapinero' => 1, 'Usaquén' => 1,
        ]);
});

test('el resumen de un rango sin solicitudes queda en ceros y sin promedio', function () {
    $solicitudes = rsSolicitudesConConteos(porEstado: [], porResiduo: [], porUpz: [], promedio: null);

    $resumen = rsServicio($solicitudes, rsResiduos())->resumen(rsFiltros());

    expect($resumen['total'])->toBe(0)
        ->and(array_sum($resumen['por_estado']))->toBe(0)
        ->and($resumen['por_residuo'])->toBe(['Ordinarios' => 0, 'Especiales' => 0])
        ->and(array_sum($resumen['por_upz']))->toBe(0)
        ->and($resumen['por_upz'])->not->toHaveKey('Sin UPZ')
        ->and($resumen['promedio_calificacion'])->toBeNull();
});

// ---------------------------------------------------------------------------
// paginar(), encabezados(), fila() y filas()
// ---------------------------------------------------------------------------

test('pagina con el tamaño de config y devuelve el paginador del repositorio', function () {
    $paginador = new LengthAwarePaginator([], 0, 20);
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('paginarReporte')->once()->with(rsFiltros(), 20)->andReturn($paginador);

    expect(rsServicio($solicitudes)->paginar(rsFiltros()))->toBe($paginador);
});

test('hay 13 encabezados y cada fila tiene 13 valores', function () {
    $servicio = rsServicio();

    expect($servicio->encabezados())->toBe([
        'N.º de solicitud', 'Fecha', 'Hora', 'Ciudadano', 'Tipo de residuo', 'UPZ', 'Dirección',
        'Prioridad', 'Estado', 'Empresa (último trámite)', 'Estado del trámite', 'Fecha de cierre', 'Calificación',
    ])
        ->and($servicio->fila(rsSolicitud()))->toHaveCount(13);
});

test('la fila usa el último trámite y da formato a fechas, hora y estados', function () {
    $solicitud = rsSolicitud(
        tramites: [
            ['empresa' => 'PromoAmbiental', 'estado' => 'cancelado'],
            ['empresa' => 'Empresa Prueba Especiales', 'estado' => 'en_ejecucion'],
        ],
        puntuacion: 4,
        fechaCierre: '2026-12-10',
    );

    expect(rsServicio()->fila($solicitud))->toBe([
        9, '03/12/2026', '09:05', 'Ana Pérez', 'Ordinarios', 'Chapinero', 'Calle 60 # 7-20',
        'media', 'en proceso', 'Empresa Prueba Especiales', 'en ejecucion', '10/12/2026', 4,
    ]);
});

test('la fila deja vacío lo que no existe y muestra Sin UPZ', function () {
    $fila = rsServicio()->fila(rsSolicitud(upz: null));

    expect($fila[5])->toBe('Sin UPZ')
        ->and(array_slice($fila, 9))->toBe([null, null, null, null]);
});

test('filas() convierte cada solicitud del repositorio en una fila sin cargarlas todas', function () {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('recorrerReporte')->once()->with(rsFiltros())
        ->andReturn(LazyCollection::make([rsSolicitud(), rsSolicitud(upz: null)]));

    $filas = rsServicio($solicitudes)->filas(rsFiltros());

    expect($filas)->toBeInstanceOf(LazyCollection::class)
        ->and($filas->all())->toHaveCount(2)
        ->and($filas->all()[1][5])->toBe('Sin UPZ');
});
