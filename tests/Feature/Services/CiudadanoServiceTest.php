<?php

/*
|--------------------------------------------------------------------------
| Pruebas del CiudadanoService
|--------------------------------------------------------------------------
|
| No usan MySQL: los repositorios se reemplazan por mocks.
|
|   php artisan test --filter=CiudadanoService
|
*/

use App\Models\Ciudadano;
use App\Models\Rol;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\RolRepositoryInterface;
use App\Services\CiudadanoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

beforeEach(function () {
    config([
        'nopad.estado_activo' => 1,
        'nopad.estado_inactivo' => 0,
        'nopad.rol_ciudadano_id' => 1,
    ]);
});

/** Repositorio de ciudadanos simulado. Por defecto: ningún email está repetido. */
function mockCiudadanos(): CiudadanoRepositoryInterface&MockInterface
{
    $ciudadanos = Mockery::mock(CiudadanoRepositoryInterface::class);
    $ciudadanos->shouldReceive('existeEmail')->andReturnFalse()->byDefault();

    return $ciudadanos;
}

/** Repositorio de roles simulado. Por defecto: el id 1 es un rol activo. */
function mockRolesCiudadano(): RolRepositoryInterface&MockInterface
{
    $roles = Mockery::mock(RolRepositoryInterface::class);
    $roles->shouldReceive('find')->with(1)
        ->andReturn(new Rol(['nombre_rol' => 'ciudadano', 'estado_rol' => 1]))
        ->byDefault();

    return $roles;
}

/** Servicio real con repositorios simulados; si no se pasa alguno, se usa uno por defecto. */
function servicioCiudadanos(
    ?CiudadanoRepositoryInterface $ciudadanos = null,
    ?RolRepositoryInterface $roles = null,
): CiudadanoService {
    return new CiudadanoService($ciudadanos ?? mockCiudadanos(), $roles ?? mockRolesCiudadano());
}

/** Datos de un ciudadano de prueba: con espacios, mayúsculas y teléfono vacío. */
function datosCiudadano(array $cambios = []): array
{
    return array_merge([
        'nombre_ciudadano' => ' Ana ',
        'apellido_ciudadano' => 'Prueba',
        'telefono_ciudadano' => '',
        'email_ciudadano' => ' Ana.Prueba@Example.TEST ',
        'contrasena_ciudadano' => ' 1234 ',
    ], $cambios);
}

test('registra un ciudadano limpio, con rol ciudadano y activo por defecto', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['nombre_ciudadano'] === 'Ana'            // sin espacios
            && $d['email_ciudadano'] === 'ana.prueba@example.test'              // en minúsculas
            && $d['telefono_ciudadano'] === null                                // '' -> null
            && $d['id_rol'] === 1                                               // rol por defecto
            && $d['estado_ciudadano'] === 1                                     // activo por defecto
            && $d['contrasena_ciudadano'] === ' 1234 ')                         // la clave no se recorta
        ->andReturn(new Ciudadano);

    expect(servicioCiudadanos($ciudadanos)->registrar(datosCiudadano()))->toBeInstanceOf(Ciudadano::class);
});

test('respeta el rol y el estado si se envían', function () {
    $roles = mockRolesCiudadano();
    $roles->shouldReceive('find')->with(2)->andReturn(new Rol(['nombre_rol' => 'gestor', 'estado_rol' => 1]));

    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['id_rol'] === 2 && $d['estado_ciudadano'] === 0)
        ->andReturn(new Ciudadano);

    servicioCiudadanos($ciudadanos, $roles)->registrar(datosCiudadano(['id_rol' => 2, 'estado_ciudadano' => 0]));
});

test('no registra un email repetido', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('existeEmail')->with('ana.prueba@example.test', null)->andReturnTrue();
    $ciudadanos->shouldNotReceive('create');

    servicioCiudadanos($ciudadanos)->registrar(datosCiudadano());
})->throws(ValidationException::class, 'Este email ya está registrado por otro ciudadano.');

test('rechaza un rol que no existe', function () {
    $roles = mockRolesCiudadano();
    $roles->shouldReceive('find')->with(9)->andReturnNull();

    servicioCiudadanos(roles: $roles)->registrar(datosCiudadano(['id_rol' => 9]));
})->throws(ValidationException::class, 'El rol seleccionado no es válido.');

test('rechaza un rol inactivo', function () {
    $roles = mockRolesCiudadano();
    $roles->shouldReceive('find')->with(5)->andReturn(new Rol(['nombre_rol' => 'viejo', 'estado_rol' => 0]));

    servicioCiudadanos(roles: $roles)->registrar(datosCiudadano(['id_rol' => 5]));
})->throws(ValidationException::class, 'El rol seleccionado no es válido.');

test('junta todos los errores en una sola excepción', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('existeEmail')->andReturnTrue();

    $roles = mockRolesCiudadano();
    $roles->shouldReceive('find')->with(9)->andReturnNull();

    try {
        servicioCiudadanos($ciudadanos, $roles)->registrar(datosCiudadano(['id_rol' => 9]));
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKeys(['email_ciudadano', 'id_rol']);

        return;
    }

    $this->fail('Debió lanzar ValidationException.');
});

test('al actualizar, su propio email no cuenta como repetido', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('existeEmail')->with('ana.prueba@example.test', 7)->once()->andReturnFalse();
    $ciudadanos->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 7 && $d['email_ciudadano'] === 'ana.prueba@example.test')
        ->andReturn(new Ciudadano);

    servicioCiudadanos($ciudadanos)->actualizar(7, datosCiudadano());
});

test('al actualizar rechaza el email de otro ciudadano', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('existeEmail')->with('ana.prueba@example.test', 7)->andReturnTrue();
    $ciudadanos->shouldNotReceive('update');

    servicioCiudadanos($ciudadanos)->actualizar(7, datosCiudadano());
})->throws(ValidationException::class, 'Este email ya está registrado por otro ciudadano.');

test('al actualizar, una contraseña vacía conserva la actual', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => ! array_key_exists('contrasena_ciudadano', $d))
        ->andReturn(new Ciudadano);

    servicioCiudadanos($ciudadanos)->actualizar(7, datosCiudadano(['contrasena_ciudadano' => '']));
});

test('cambiarContrasena actualiza solo la contraseña', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('update')
        ->with(7, ['contrasena_ciudadano' => 'clave nueva'])->once()
        ->andReturn(new Ciudadano);

    servicioCiudadanos($ciudadanos)->cambiarContrasena(7, 'clave nueva');
});

test('inactivar y activar cambian el estado', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('cambiarEstado')->with(7, 0)->once()->andReturn(new Ciudadano);
    $ciudadanos->shouldReceive('cambiarEstado')->with(7, 1)->once()->andReturn(new Ciudadano);

    $servicio = servicioCiudadanos($ciudadanos);
    $servicio->inactivar(7);
    $servicio->activar(7);
});

test('listar delega la búsqueda al repositorio', function () {
    $pagina = new LengthAwarePaginator([], 0, 15);
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('buscar')->with('ana', 15, null)->once()->andReturn($pagina);

    expect(servicioCiudadanos($ciudadanos)->listar('ana'))->toBe($pagina);
});

test('listar pasa el filtro de estado al repositorio', function () {
    $pagina = new LengthAwarePaginator([], 0, 15);
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('buscar')->with(null, 15, 0)->once()->andReturn($pagina);

    expect(servicioCiudadanos($ciudadanos)->listar(estado: 0))->toBe($pagina);
});

test('registrarPersonal crea gestores y operativos activos', function (int $idRol) {
    config(['nopad.rol_gestor_id' => 2, 'nopad.rol_operativo_id' => 4]);

    $roles = mockRolesCiudadano();
    $roles->shouldReceive('find')->with($idRol)->andReturn(new Rol(['nombre_rol' => 'personal', 'estado_rol' => 1]));

    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['id_rol'] === $idRol && $d['estado_ciudadano'] === 1)
        ->andReturn(new Ciudadano);

    servicioCiudadanos($ciudadanos, $roles)
        ->registrarPersonal(datosCiudadano(['id_rol' => $idRol, 'estado_ciudadano' => 0]));
})->with(['gestor' => 2, 'operativo' => 4]);

test('registrarPersonal rechaza ciudadano, administrador o rol vacío', function (?int $idRol) {
    config(['nopad.rol_gestor_id' => 2, 'nopad.rol_operativo_id' => 4]);

    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldNotReceive('create');

    servicioCiudadanos($ciudadanos)->registrarPersonal(datosCiudadano(['id_rol' => $idRol]));
})->with(['ciudadano' => 1, 'administrador' => 3, 'sin rol' => null])
    ->throws(ValidationException::class, 'El administrador solo puede crear cuentas de gestor u operativo.');

test('inactivarPorAdministrador inactiva otra cuenta', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('cambiarEstado')->with(7, 0)->once()->andReturn(new Ciudadano);

    servicioCiudadanos($ciudadanos)->inactivarPorAdministrador(7, 3);
});

test('inactivarPorAdministrador no deja inactivar la propia cuenta', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldNotReceive('cambiarEstado');

    servicioCiudadanos($ciudadanos)->inactivarPorAdministrador(3, 3);
})->throws(ValidationException::class, 'No puedes inactivar tu propia cuenta.');

test('obtener carga el rol del ciudadano', function () {
    $ciudadano = new Ciudadano;
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('find')->with(7, ['rol'])->once()->andReturn($ciudadano);

    expect(servicioCiudadanos($ciudadanos)->obtener(7))->toBe($ciudadano);
});

test('obtener lanza 404 si el ciudadano no existe', function () {
    $ciudadanos = mockCiudadanos();
    $ciudadanos->shouldReceive('find')->andReturnNull();

    servicioCiudadanos($ciudadanos)->obtener(99);
})->throws(ModelNotFoundException::class);
