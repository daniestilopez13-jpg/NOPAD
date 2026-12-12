<?php

/*
|--------------------------------------------------------------------------
| DatabaseSeeder (php artisan db:seed, sin --class)
|--------------------------------------------------------------------------
|
| No usa MySQL: CiudadanoService se reemplaza por un mock. Qué crea cada
| usuario ya lo prueba UsuariosPruebaSeederTest.
|
|   php artisan test --filter=DatabaseSeederTest
|
*/

use App\Models\Ciudadano;
use App\Services\CiudadanoService;
use Mockery\MockInterface;

test('db:seed sin --class crea los usuarios de prueba y no falla', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')->times(3)
            ->andReturnUsing(fn (array $datos) => (new Ciudadano)->forceFill(['id_ciudadano' => 100, ...$datos]));
    });

    $this->artisan('db:seed')
        ->expectsOutputToContain('gestor@prueba.com (gestor): creado (id 100).')
        ->expectsOutputToContain('administrador@prueba.com (administrador): creado (id 100).')
        ->expectsOutputToContain('operativo@prueba.com (operativo): creado (id 100).')
        ->assertSuccessful();
});
