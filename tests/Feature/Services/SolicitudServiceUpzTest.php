<?php

/*
|--------------------------------------------------------------------------
| Pruebas de la regla de la UPZ en SolicitudService
|--------------------------------------------------------------------------
|
| La UPZ es obligatoria y debe ser una de las 5 UPZ de Chapinero
| (config('nopad.upz_chapinero')). No usan MySQL: los repositorios son mocks.
|
|   php artisan test --filter=SolicitudServiceUpz
|
*/

use App\Models\Ciudadano;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use App\Services\SolicitudService;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

beforeEach(function () {
    config([
        'nopad.estado_activo' => 1,
        'nopad.residuo.ordinarios' => 'Ordinarios',
        'nopad.residuo.especiales' => 'Especiales',
        'nopad.upz_chapinero' => ['El Refugio', 'San Isidro-Patios', 'Pardo Rubio', 'Chicó Lago', 'Chapinero'],
    ]);
});

/**
 * Servicio real con repositorios simulados: el ciudadano 1 está activo,
 * el residuo 1 es Ordinarios y find(5) devuelve una solicitud pendiente.
 */
function servicioSolicitudesUpz(SolicitudRepositoryInterface&MockInterface $solicitudes): SolicitudService
{
    $solicitudes->shouldReceive('find')->with(5)
        ->andReturnUsing(fn () => (new Solicitud)->forceFill([
            'id_solicitud' => 5,
            'id_ciudadano' => 1,
            'estado_solicitud' => 'pendiente',
        ]))
        ->byDefault();

    $ciudadanos = Mockery::mock(CiudadanoRepositoryInterface::class);
    $ciudadanos->shouldReceive('find')->with(1)
        ->andReturn((new Ciudadano)->forceFill(['id_ciudadano' => 1, 'id_rol' => 1, 'estado_ciudadano' => 1]));

    $residuos = Mockery::mock(ResiduoRepositoryInterface::class);
    $residuos->shouldReceive('find')->with(1)->andReturn(new Residuo(['nombre_tipo_residuo' => 'Ordinarios']));

    return new SolicitudService($solicitudes, $ciudadanos, $residuos, Mockery::mock(TramiteRepositoryInterface::class));
}

/** Datos válidos de una solicitud nueva con la UPZ indicada. */
function datosSolicitudUpz(mixed $upz): array
{
    return [
        'id_ciudadano' => 1,
        'id_residuo' => 1,
        'direccion' => 'Calle 60 # 5-10',
        'upz' => $upz,
    ];
}

/** Ejecuta la acción y devuelve los errores de validación (vacío si no hubo ninguno). */
function erroresUpz(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

test('registra una solicitud con cualquiera de las 5 UPZ de Chapinero', function (string $upz) {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['upz'] === $upz)
        ->andReturnUsing(fn (array $d) => (new Solicitud)->forceFill($d));

    $solicitud = servicioSolicitudesUpz($solicitudes)->registrar(datosSolicitudUpz($upz));

    expect($solicitud->upz)->toBe($upz);
})->with(['El Refugio', 'San Isidro-Patios', 'Pardo Rubio', 'Chicó Lago', 'Chapinero']);

test('la UPZ se guarda sin espacios al inicio ni al final', function () {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['upz'] === 'Pardo Rubio')
        ->andReturnUsing(fn (array $d) => (new Solicitud)->forceFill($d));

    servicioSolicitudesUpz($solicitudes)->registrar(datosSolicitudUpz('  Pardo Rubio  '));
});

test('rechaza una UPZ que no está en la lista', function (string $upz) {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldNotReceive('create');

    $errores = erroresUpz(fn () => servicioSolicitudesUpz($solicitudes)->registrar(datosSolicitudUpz($upz)));

    expect($errores)->toBe(['upz' => ['La UPZ seleccionada no es una UPZ de Chapinero.']]);
})->with(['Chapinero Central', 'Chico Lago', 'chapinero', 'Usaquén']);

test('rechaza una solicitud sin UPZ', function (mixed $upz) {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldNotReceive('create');

    $errores = erroresUpz(fn () => servicioSolicitudesUpz($solicitudes)->registrar(datosSolicitudUpz($upz)));

    expect($errores)->toBe(['upz' => ['Debes elegir una UPZ.']]);
})->with(['vacía' => '', 'solo espacios' => '   ', 'null' => null]);

test('rechaza una solicitud que no envía el campo upz', function () {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldNotReceive('create');

    $datos = datosSolicitudUpz('Chapinero');
    unset($datos['upz']);

    $errores = erroresUpz(fn () => servicioSolicitudesUpz($solicitudes)->registrar($datos));

    expect($errores)->toBe(['upz' => ['Debes elegir una UPZ.']]);
});

test('al actualizar acepta una UPZ de la lista', function () {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 5 && $d === ['upz' => 'El Refugio'])
        ->andReturn(new Solicitud);

    servicioSolicitudesUpz($solicitudes)->actualizar(5, ['upz' => 'El Refugio']);
});

test('al actualizar rechaza una UPZ vacía o fuera de la lista', function (string $upz, string $mensaje) {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldNotReceive('update');

    $errores = erroresUpz(fn () => servicioSolicitudesUpz($solicitudes)->actualizar(5, ['upz' => $upz]));

    expect($errores)->toBe(['upz' => [$mensaje]]);
})->with([
    'vacía' => ['', 'Debes elegir una UPZ.'],
    'fuera de la lista' => ['Chapinero Central', 'La UPZ seleccionada no es una UPZ de Chapinero.'],
]);

test('al actualizar sin enviar upz no la vuelve a validar', function () {
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $d === ['direccion' => 'Calle 9'])
        ->andReturn(new Solicitud);

    servicioSolicitudesUpz($solicitudes)->actualizar(5, ['direccion' => 'Calle 9']);
});
