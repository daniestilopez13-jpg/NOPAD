<?php

/*
|--------------------------------------------------------------------------
| Pruebas del RolService
|--------------------------------------------------------------------------
|
| No usan MySQL: el repositorio se reemplaza por un mock.
|
| Los mocks se crean con funciones auxiliares y variables locales
| (no con $this) para que el editor conozca su tipo y no marque
| "Undefined property".
|
|   php artisan test --filter=RolService
|
*/

use App\Models\Rol;
use App\Repositories\Contracts\RolRepositoryInterface;
use App\Services\RolService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;


beforeEach(function () {
    config([
        'nopad.estado_activo' => 1,
        'nopad.estado_inactivo' => 0,
    ]);
});

/** Repositorio de roles simulado. Por defecto: ningún nombre de rol está repetido. */
function mockRoles(): RolRepositoryInterface&MockInterface
{
    $roles = Mockery::mock(RolRepositoryInterface::class);
    $roles->shouldReceive('existeNombre')->andReturnFalse()->byDefault();

    return $roles;
}

/** Servicio real con el repositorio simulado. */
function servicioRoles(?RolRepositoryInterface $roles = null): RolService
{
    return new RolService($roles ?? mockRoles());
}

/** Datos de un rol de prueba. */
function datosRol(array $cambios = []): array
{
    return array_merge([
        'nombre_rol' => ' supervisor ',
        'descripcion_rol' => '',
    ], $cambios);
}

test('registra un rol limpio y activo por defecto', function () {
    $roles = mockRoles();
    $roles->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['nombre_rol'] === 'supervisor'
            && $d['descripcion_rol'] === null
            && $d['estado_rol'] === 1)
        ->andReturn(new Rol);

    expect(servicioRoles($roles)->registrar(datosRol()))->toBeInstanceOf(Rol::class);
});

test('no registra un nombre de rol repetido', function () {
    $roles = mockRoles();
    $roles->shouldReceive('existeNombre')->with('supervisor', null)->andReturnTrue();
    $roles->shouldNotReceive('create');

    servicioRoles($roles)->registrar(datosRol());
})->throws(ValidationException::class, 'Ya existe un rol con este nombre.');

test('al actualizar, su propio nombre no cuenta como repetido', function () {
    $roles = mockRoles();
    $roles->shouldReceive('existeNombre')->with('supervisor', 5)->once()->andReturnFalse();
    $roles->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 5 && $d['nombre_rol'] === 'supervisor')
        ->andReturn(new Rol);

    servicioRoles($roles)->actualizar(5, datosRol());
});

test('al actualizar rechaza el nombre de otro rol', function () {
    $roles = mockRoles();
    $roles->shouldReceive('existeNombre')->with('supervisor', 5)->andReturnTrue();
    $roles->shouldNotReceive('update');

    servicioRoles($roles)->actualizar(5, datosRol());
})->throws(ValidationException::class, 'Ya existe un rol con este nombre.');

test('listar entrega el paginador del repositorio', function () {
    $pagina = new LengthAwarePaginator([], 0, 15);
    $roles = mockRoles();
    $roles->shouldReceive('paginate')->with(15)->once()->andReturn($pagina);

    expect(servicioRoles($roles)->listar())->toBe($pagina);
});

test('obtener devuelve el rol', function () {
    $rol = new Rol;
    $roles = mockRoles();
    $roles->shouldReceive('find')->with(1)->once()->andReturn($rol);

    expect(servicioRoles($roles)->obtener(1))->toBe($rol);
});

test('obtener lanza 404 si el rol no existe', function () {
    $roles = mockRoles();
    $roles->shouldReceive('find')->andReturnNull();

    servicioRoles($roles)->obtener(99);
})->throws(ModelNotFoundException::class);
