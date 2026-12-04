<?php

/*
|--------------------------------------------------------------------------
| UsuariosPruebaSeeder (gestor, administrador y operativo de prueba)
|--------------------------------------------------------------------------
|
| No usa MySQL: CiudadanoService se reemplaza por un mock.
|
|   php artisan test --filter=UsuariosPruebaSeederTest
|
*/

use App\Models\Ciudadano;
use App\Services\CiudadanoService;
use Database\Seeders\UsuariosPruebaSeeder;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

/** Ciudadano que devuelve el Service al registrar. */
function ciudadanoSembrado(array $datos, int $id): Ciudadano
{
    $ciudadano = new Ciudadano($datos);
    $ciudadano->id_ciudadano = $id;

    return $ciudadano;
}

test('crea el gestor, el administrador y el operativo con su rol y contraseña', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        foreach ([['gestor', 2, 'GestorPrueba2026'], ['administrador', 3, 'AdministradorPrueba2026'], ['operativo', 4, 'OperativoPrueba2026']] as $i => [$rol, $idRol, $clave]) {
            $mock->shouldReceive('registrar')->once()
                ->with(Mockery::on(fn (array $d) => $d['email_ciudadano'] === "{$rol}@prueba.com"
                    && $d['id_rol'] === config("nopad.rol_{$rol}_id")
                    && $d['id_rol'] === $idRol
                    && $d['contrasena_ciudadano'] === $clave
                    && $d['apellido_ciudadano'] === 'Prueba'))
                ->andReturnUsing(fn (array $d) => ciudadanoSembrado($d, 100 + $i));
        }
    });

    $this->artisan('db:seed', ['--class' => UsuariosPruebaSeeder::class])
        ->expectsOutputToContain('gestor@prueba.com (gestor): creado (id 100).')
        ->expectsOutputToContain('administrador@prueba.com (administrador): creado (id 101).')
        ->expectsOutputToContain('operativo@prueba.com (operativo): creado (id 102).')
        ->assertSuccessful();
});

test('si el email ya existe, lo deja como está y sigue con los demás', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')
            ->with(Mockery::on(fn (array $d) => $d['email_ciudadano'] === 'gestor@prueba.com'))
            ->once()
            ->andThrow(ValidationException::withMessages([
                'email_ciudadano' => 'Este email ya está registrado por otro ciudadano.',
            ]));
        $mock->shouldReceive('registrar')
            ->with(Mockery::on(fn (array $d) => $d['email_ciudadano'] !== 'gestor@prueba.com'))
            ->twice()
            ->andReturnUsing(fn (array $d) => ciudadanoSembrado($d, 200));
    });

    $this->artisan('db:seed', ['--class' => UsuariosPruebaSeeder::class])
        ->expectsOutputToContain('gestor@prueba.com (gestor): ya existía, no se modifica.')
        ->expectsOutputToContain('operativo@prueba.com (operativo): creado (id 200).')
        ->assertSuccessful();
});

test('relanza los errores que no son de email repetido', function (array $errores) {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) use ($errores) {
        $mock->shouldReceive('registrar')->once()->andThrow(ValidationException::withMessages($errores));
    });

    expect(fn () => app(UsuariosPruebaSeeder::class)->run(app(CiudadanoService::class)))
        ->toThrow(ValidationException::class);
})->with([
    'rol inválido' => [['id_rol' => 'El rol seleccionado no es válido.']],
    'email repetido y rol inválido' => [[
        'email_ciudadano' => 'Este email ya está registrado por otro ciudadano.',
        'id_rol' => 'El rol seleccionado no es válido.',
    ]],
]);

test('en producción no crea a nadie', function () {
    $this->app['env'] = 'production';

    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('registrar');
    });

    app(UsuariosPruebaSeeder::class)->run(app(CiudadanoService::class));
});
