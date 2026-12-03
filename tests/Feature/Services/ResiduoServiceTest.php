<?php

/*
|--------------------------------------------------------------------------
| Pruebas del ResiduoService
|--------------------------------------------------------------------------
|
| No usan MySQL: el repositorio se reemplaza por un mock.
| Este service solo consulta (no crea ni modifica), así que las reglas
| a probar son: entregar lo que devuelve el repositorio y lanzar 404
| cuando el tipo de residuo no existe.
|
|   php artisan test --filter=ResiduoService
|
*/

use App\Models\Residuo;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Services\ResiduoService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Mockery\MockInterface;

// Arranca Laravel en cada prueba (config(), DB, modelos...).

/** Repositorio de residuos simulado (sin respuestas por defecto: cada prueba define la suya). */
function mockResiduos(): ResiduoRepositoryInterface&MockInterface
{
    return Mockery::mock(ResiduoRepositoryInterface::class);
}

/** Servicio real con el repositorio simulado. */
function servicioResiduos(?ResiduoRepositoryInterface $residuos = null): ResiduoService
{
    return new ResiduoService($residuos ?? mockResiduos());
}

test('listar entrega los tipos de residuo del repositorio', function () {
    $tipos = new Collection([
        new Residuo(['nombre_tipo_residuo' => 'Ordinarios']),
        new Residuo(['nombre_tipo_residuo' => 'Especiales']),
    ]);

    $residuos = mockResiduos();
    $residuos->shouldReceive('all')->withNoArgs()->once()->andReturn($tipos);

    expect(servicioResiduos($residuos)->listar())->toBe($tipos);
});

test('obtener devuelve el tipo de residuo', function () {
    $residuo = new Residuo(['nombre_tipo_residuo' => 'Ordinarios']);

    $residuos = mockResiduos();
    $residuos->shouldReceive('find')->with(1)->once()->andReturn($residuo);

    expect(servicioResiduos($residuos)->obtener(1))->toBe($residuo);
});

test('obtener lanza 404 si el tipo de residuo no existe', function () {
    $residuos = mockResiduos();
    $residuos->shouldReceive('find')->with(99)->once()->andReturnNull();

    servicioResiduos($residuos)->obtener(99);
})->throws(ModelNotFoundException::class);

test('obtenerPorNombre devuelve el tipo de residuo', function () {
    $residuo = new Residuo(['nombre_tipo_residuo' => 'Especiales']);

    $residuos = mockResiduos();
    $residuos->shouldReceive('findByNombre')->with('Especiales')->once()->andReturn($residuo);

    expect(servicioResiduos($residuos)->obtenerPorNombre('Especiales'))->toBe($residuo);
});

test('obtenerPorNombre lanza 404 si el nombre no existe', function () {
    $residuos = mockResiduos();
    $residuos->shouldReceive('findByNombre')->with('Peligrosos')->once()->andReturnNull();

    servicioResiduos($residuos)->obtenerPorNombre('Peligrosos');
})->throws(ModelNotFoundException::class);
