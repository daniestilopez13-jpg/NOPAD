<?php

/*
|--------------------------------------------------------------------------
| Pruebas de obtenerDelCiudadano() y actualizarDelCiudadano() (SolicitudService)
|--------------------------------------------------------------------------
|
| Un ciudadano solo puede ver y editar sus propias solicitudes.
| No usan MySQL: los repositorios son mocks.
|
|   php artisan test --filter=SolicitudServiceDueno
|
*/

use App\Models\Solicitud;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use App\Services\SolicitudService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Mockery\MockInterface;

/** Solicitud 5, pendiente, del ciudadano 1. */
function solicitudDueno(): Solicitud
{
    return (new Solicitud)->forceFill([
        'id_solicitud' => 5,
        'id_ciudadano' => 1,
        'estado_solicitud' => 'pendiente',
    ]);
}

/** Repositorio de solicitudes: la 5 existe (del ciudadano 1); la 99 no existe. */
function mockSolicitudesDueno(): SolicitudRepositoryInterface&MockInterface
{
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('find')->with(5)->andReturnUsing(fn () => solicitudDueno())->byDefault();
    $solicitudes->shouldReceive('find')->with(99)->andReturnNull()->byDefault();
    $solicitudes->shouldReceive('findDetalle')->with(5)->andReturnUsing(fn () => solicitudDueno())->byDefault();
    $solicitudes->shouldReceive('findDetalle')->with(99)->andReturnNull()->byDefault();

    return $solicitudes;
}

function servicioSolicitudesDueno(SolicitudRepositoryInterface $solicitudes): SolicitudService
{
    return new SolicitudService(
        $solicitudes,
        Mockery::mock(CiudadanoRepositoryInterface::class),
        Mockery::mock(ResiduoRepositoryInterface::class),
        Mockery::mock(TramiteRepositoryInterface::class),
    );
}

test('el dueño ve el detalle de su solicitud', function () {
    $solicitud = servicioSolicitudesDueno(mockSolicitudesDueno())->obtenerDelCiudadano(5, 1);

    expect($solicitud->id_solicitud)->toBe(5);
});

test('otro ciudadano no puede ver la solicitud (403)', function () {
    expect(fn () => servicioSolicitudesDueno(mockSolicitudesDueno())->obtenerDelCiudadano(5, 3))
        ->toThrow(AuthorizationException::class, 'No tienes permiso para ver esta solicitud.');
});

test('ver una solicitud que no existe lanza 404', function () {
    servicioSolicitudesDueno(mockSolicitudesDueno())->obtenerDelCiudadano(99, 1);
})->throws(ModelNotFoundException::class);

test('el dueño actualiza su solicitud con las reglas de actualizar()', function () {
    $solicitudes = mockSolicitudesDueno();
    $solicitudes->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 5 && $d === ['direccion' => 'Calle 9'])   // id_ciudadano se ignora
        ->andReturn(new Solicitud);

    servicioSolicitudesDueno($solicitudes)->actualizarDelCiudadano(5, 1, [
        'direccion' => ' Calle 9 ',
        'id_ciudadano' => 3,
    ]);
});

test('otro ciudadano no puede actualizar la solicitud (403)', function () {
    $solicitudes = mockSolicitudesDueno();
    $solicitudes->shouldNotReceive('update');

    expect(fn () => servicioSolicitudesDueno($solicitudes)->actualizarDelCiudadano(5, 3, ['direccion' => 'Calle 9']))
        ->toThrow(AuthorizationException::class, 'No tienes permiso para modificar esta solicitud.');
});

test('actualizar una solicitud que no existe lanza 404', function () {
    $solicitudes = mockSolicitudesDueno();
    $solicitudes->shouldNotReceive('update');

    servicioSolicitudesDueno($solicitudes)->actualizarDelCiudadano(99, 1, ['direccion' => 'Calle 9']);
})->throws(ModelNotFoundException::class);
