<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de AdminCiudadanoController (cuentas que gestiona el administrador)
|--------------------------------------------------------------------------
|
| Sin MySQL: CiudadanoService es un mock y el administrador con sesión es un
| modelo en memoria (id 99). Las reglas de negocio (solo gestor u operativo,
| no inactivar la propia cuenta, email repetido) ya las prueba
| CiudadanoServiceTest.
|
| Requieren las rutas admin.ciudadanos.* en routes/web.php.
|
|   php artisan test --filter=AdministracionTest
|
*/

use App\Models\Ciudadano;
use App\Models\Rol;
use App\Services\CiudadanoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Tests\TestCase;

/** Cuenta en memoria con su rol, como la entrega el Service. */
function cuentaAdmin(int $id, string $nombre, string $rol = 'ciudadano', int $estado = 1): Ciudadano
{
    $cuenta = (new Ciudadano)->forceFill([
        'id_ciudadano' => $id,
        'id_rol' => config("nopad.rol_{$rol}_id"),
        'nombre_ciudadano' => $nombre,
        'apellido_ciudadano' => 'Prueba',
        'email_ciudadano' => mb_strtolower($nombre).'@example.test',
        'estado_ciudadano' => $estado,
    ]);
    $cuenta->setRelation('rol', (new Rol)->forceFill(['nombre_rol' => $rol]));

    return $cuenta;
}

/** Página del listado con las cuentas indicadas. */
function paginaCuentas(array $cuentas): LengthAwarePaginator
{
    return new LengthAwarePaginator($cuentas, count($cuentas), 15);
}

function administradorConSesion(): TestCase
{
    return test()->actingAs(ciudadanoConRol('administrador'), 'ciudadano');
}

/** Datos válidos del formulario de nueva cuenta. */
function datosPersonal(array $cambios = []): array
{
    return array_merge([
        'nombre_ciudadano' => 'Gina',
        'apellido_ciudadano' => 'Gestora',
        'telefono_ciudadano' => '3001234567',
        'email_ciudadano' => 'gina@example.test',
        'contrasena_ciudadano' => 'ClaveSegura1',
        'contrasena_ciudadano_confirmation' => 'ClaveSegura1',
        'id_rol' => (string) config('nopad.rol_gestor_id'),
    ], $cambios);
}

// ---------------------------------------------------------------------------
// Acceso
// ---------------------------------------------------------------------------

test('sin sesión, las pantallas de administración mandan al login', function () {
    $this->get(route('admin.ciudadanos.index'))->assertRedirect(route('login'));
    $this->get(route('admin.ciudadanos.create'))->assertRedirect(route('login'));
    $this->post(route('admin.ciudadanos.store'), datosPersonal())->assertRedirect(route('login'));
    $this->patch(route('admin.ciudadanos.activar', 7))->assertRedirect(route('login'));
    $this->delete(route('admin.ciudadanos.destroy', 7))->assertRedirect(route('login'));
});

test('otros roles no entran a administración (403)', function (string $rol) {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('registrarPersonal');
        $mock->shouldNotReceive('activar');
        $mock->shouldNotReceive('inactivarPorAdministrador');
    });

    $sesion = $this->actingAs(ciudadanoConRol($rol), 'ciudadano');

    $sesion->get(route('admin.ciudadanos.index'))->assertRedirect(route('error', 403));
    $sesion->get(route('admin.ciudadanos.create'))->assertRedirect(route('error', 403));
    $sesion->post(route('admin.ciudadanos.store'), datosPersonal())->assertRedirect(route('error', 403));
    $sesion->patch(route('admin.ciudadanos.activar', 7))->assertRedirect(route('error', 403));
    $sesion->delete(route('admin.ciudadanos.destroy', 7))->assertRedirect(route('error', 403));
})->with(['ciudadano', 'gestor', 'operativo']);

// ---------------------------------------------------------------------------
// Listado
// ---------------------------------------------------------------------------

test('el listado muestra todas las cuentas con su rol y su estado', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listar')->once()->with(null, 15, null)->andReturn(paginaCuentas([
            cuentaAdmin(10, 'Luis'),
            cuentaAdmin(11, 'Olga', 'operativo', 0),
        ]));
    });

    administradorConSesion()
        ->get(route('admin.ciudadanos.index'))
        ->assertOk()
        ->assertSeeInOrder(['Luis Prueba', 'luis@example.test', 'ciudadano', 'Activa'])
        ->assertSeeInOrder(['Olga Prueba', 'olga@example.test', 'operativo', 'Inactiva']);
});

test('el filtro por estado llega al Service', function (string $filtro, int $estado) {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) use ($estado) {
        $mock->shouldReceive('listar')->once()->with(null, 15, $estado)->andReturn(paginaCuentas([]));
    });

    administradorConSesion()
        ->get(route('admin.ciudadanos.index', ['estado' => $filtro]))
        ->assertOk()
        ->assertSee('No hay cuentas para mostrar.');
})->with([
    'activas' => ['activas', 1],
    'inactivas' => ['inactivas', 0],
]);

test('un filtro inválido vuelve al listado sin filtro con el error', function () {
    $this->mock(CiudadanoService::class)->shouldNotReceive('listar');

    administradorConSesion()
        ->get(route('admin.ciudadanos.index', ['estado' => 'borradas']))
        ->assertRedirect(route('admin.ciudadanos.index'))
        ->assertSessionHasErrors(['estado' => 'Elige un estado de la lista.']);
});

test('una cuenta activa se inactiva con DELETE y una inactiva se activa con PATCH', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listar')->andReturn(paginaCuentas([
            cuentaAdmin(10, 'Luis'),
            cuentaAdmin(11, 'Olga', 'operativo', 0),
        ]));
    });

    $html = administradorConSesion()->get(route('admin.ciudadanos.index'))->assertOk()->getContent();

    expect($html)
        ->toContain('action="'.route('admin.ciudadanos.destroy', 10).'"')
        ->toContain('action="'.route('admin.ciudadanos.activar', 11).'"')
        ->not->toContain('action="'.route('admin.ciudadanos.activar', 10).'"')
        ->not->toContain('action="'.route('admin.ciudadanos.destroy', 11).'"')
        ->toContain('name="_method" value="DELETE"')
        ->toContain('name="_method" value="PATCH"');
});

test('la cuenta del propio administrador no tiene botón de inactivar', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listar')->andReturn(paginaCuentas([cuentaAdmin(99, 'Yo', 'administrador')]));
    });

    administradorConSesion()
        ->get(route('admin.ciudadanos.index'))
        ->assertOk()
        ->assertSee('Tu cuenta')
        ->assertDontSee('action="'.route('admin.ciudadanos.destroy', 99).'"', false);
});

test('el listado escapa los datos de las cuentas', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listar')->andReturn(paginaCuentas([cuentaAdmin(10, '<script>alert(1)</script>')]));
    });

    $html = administradorConSesion()->get(route('admin.ciudadanos.index'))->assertOk()->getContent();

    expect($html)->toContain('&lt;script&gt;')->not->toContain('<script>alert(1)</script>');
});

// ---------------------------------------------------------------------------
// Crear cuenta de gestor u operativo
// ---------------------------------------------------------------------------

test('el formulario solo ofrece los roles gestor y operativo', function () {
    administradorConSesion()
        ->get(route('admin.ciudadanos.create'))
        ->assertOk()
        ->assertSee('<option value="'.config('nopad.rol_gestor_id').'"', false)
        ->assertSee('<option value="'.config('nopad.rol_operativo_id').'"', false)
        ->assertDontSee('<option value="'.config('nopad.rol_ciudadano_id').'"', false)
        ->assertDontSee('<option value="'.config('nopad.rol_administrador_id').'"', false);
});

test('crea la cuenta con los datos validados y vuelve al listado', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrarPersonal')->once()
            ->withArgs(fn (array $d) => $d['email_ciudadano'] === 'gina@example.test'
                && $d['id_rol'] === (string) config('nopad.rol_gestor_id')
                && ! array_key_exists('estado_ciudadano', $d)
                && ! array_key_exists('contrasena_ciudadano_confirmation', $d))
            ->andReturn(cuentaAdmin(20, 'Gina', 'gestor'));
    });

    administradorConSesion()
        ->post(route('admin.ciudadanos.store'), datosPersonal(['estado_ciudadano' => 0]))
        ->assertRedirect(route('admin.ciudadanos.index'))
        ->assertSessionHas('success', 'La cuenta de Gina quedó creada.');
});

test('sin datos no llama al Service y muestra los errores', function () {
    $this->mock(CiudadanoService::class)->shouldNotReceive('registrarPersonal');

    administradorConSesion()
        ->from(route('admin.ciudadanos.create'))
        ->post(route('admin.ciudadanos.store'), [])
        ->assertRedirect(route('admin.ciudadanos.create'))
        ->assertSessionHasErrors([
            'nombre_ciudadano' => 'Escribe el nombre.',
            'apellido_ciudadano' => 'Escribe el apellido.',
            'email_ciudadano' => 'Escribe el email.',
            'contrasena_ciudadano' => 'Escribe una contraseña.',
            'id_rol' => 'Elige el rol de la cuenta.',
        ]);
});

test('las contraseñas deben coincidir', function () {
    $this->mock(CiudadanoService::class)->shouldNotReceive('registrarPersonal');

    administradorConSesion()
        ->from(route('admin.ciudadanos.create'))
        ->post(route('admin.ciudadanos.store'), datosPersonal(['contrasena_ciudadano_confirmation' => 'Otra']))
        ->assertSessionHasErrors(['contrasena_ciudadano' => 'Las contraseñas no coinciden.']);
});

test('si el Service rechaza el rol, vuelve al formulario con su mensaje', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrarPersonal')->andThrow(ValidationException::withMessages([
            'id_rol' => 'El administrador solo puede crear cuentas de gestor u operativo.',
        ]));
    });

    administradorConSesion()
        ->from(route('admin.ciudadanos.create'))
        ->post(route('admin.ciudadanos.store'), datosPersonal(['id_rol' => (string) config('nopad.rol_administrador_id')]))
        ->assertRedirect(route('admin.ciudadanos.create'))
        ->assertSessionHasErrors(['id_rol' => 'El administrador solo puede crear cuentas de gestor u operativo.']);
});

// ---------------------------------------------------------------------------
// Activar e inactivar
// ---------------------------------------------------------------------------

test('PATCH activa la cuenta y vuelve al listado', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('activar')->once()->with(7)->andReturn(cuentaAdmin(7, 'Luis'));
    });

    administradorConSesion()
        ->patch(route('admin.ciudadanos.activar', 7))
        ->assertRedirect(route('admin.ciudadanos.index'))
        ->assertSessionHas('success', 'La cuenta de Luis quedó activa.');
});

test('DELETE inactiva la cuenta con el administrador de la sesión', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('inactivarPorAdministrador')->once()
            ->with(7, 99)                                   // el id del administrador sale de la sesión
            ->andReturn(cuentaAdmin(7, 'Luis', 'ciudadano', 0));
    });

    administradorConSesion()
        ->delete(route('admin.ciudadanos.destroy', 7))
        ->assertRedirect(route('admin.ciudadanos.index'))
        ->assertSessionHas('success', 'La cuenta de Luis quedó inactiva.');
});

test('si intenta inactivar su propia cuenta, vuelve al listado con el mensaje', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('inactivarPorAdministrador')->andThrow(ValidationException::withMessages([
            'cuenta' => 'No puedes inactivar tu propia cuenta.',
        ]));
    });

    administradorConSesion()
        ->from(route('admin.ciudadanos.index'))
        ->delete(route('admin.ciudadanos.destroy', 99))
        ->assertRedirect(route('admin.ciudadanos.index'))
        ->assertSessionHasErrors(['cuenta' => 'No puedes inactivar tu propia cuenta.']);
});

test('una cuenta que no existe responde 404', function (string $metodo, string $ruta, string $accion) {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) use ($accion) {
        $mock->shouldReceive($accion)
            ->andThrow((new ModelNotFoundException)->setModel(Ciudadano::class, [500]));
    });

    administradorConSesion()
        ->{$metodo}(route($ruta, 500))
        ->assertRedirect(route('error', 404));
})->with([
    'activar' => ['patch', 'admin.ciudadanos.activar', 'activar'],
    'inactivar' => ['delete', 'admin.ciudadanos.destroy', 'inactivarPorAdministrador'],
]);

test('un id que no es número no llega al controlador', function () {
    $this->mock(CiudadanoService::class)->shouldNotReceive('activar');

    // Ninguna ruta PATCH coincide y la ruta fallback solo atiende GET: 405.
    administradorConSesion()
        ->patch('/admin/ciudadanos/abc/activar')
        ->assertRedirect(route('error', 405));
});
