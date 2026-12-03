<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de RegistroController (registro público)
|--------------------------------------------------------------------------
|
| No usan MySQL: CiudadanoService se reemplaza por un mock. Las reglas de
| negocio del registro (email repetido, rol por defecto) ya las prueba
| CiudadanoServiceTest.
|
|   php artisan test --filter=RegistroTest
|
*/

use App\Models\Ciudadano;
use App\Services\CiudadanoService;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

/**
 * Datos válidos del formulario de registro.
 *
 * @return array<string, string>
 */
function formularioRegistro(array $cambios = []): array
{
    return array_merge([
        'nombre_ciudadano' => 'Ana',
        'apellido_ciudadano' => 'Prueba',
        'telefono_ciudadano' => '+57 300 000 0001',
        'email_ciudadano' => 'ana.prueba@example.test',
        'contrasena_ciudadano' => 'secreto123',
        'contrasena_ciudadano_confirmation' => 'secreto123',
    ], $cambios);
}

test('muestra el formulario de registro', function () {
    $this->get(route('registro.create'))
        ->assertOk()
        ->assertSee('Crear cuenta')
        ->assertSee('name="contrasena_ciudadano_confirmation"', false);
});

test('registra al ciudadano y lo manda al login', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')
            ->once()
            ->with([
                'nombre_ciudadano' => 'Ana',
                'apellido_ciudadano' => 'Prueba',
                'telefono_ciudadano' => '+57 300 000 0001',
                'email_ciudadano' => 'ana.prueba@example.test',
                'contrasena_ciudadano' => 'secreto123',
            ])
            ->andReturn(new Ciudadano);
    });

    $this->post(route('registro.store'), formularioRegistro())
        ->assertRedirect(route('login'))
        ->assertSessionHas('success');
});

test('el formulario no puede elegir rol ni estado', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')
            ->once()
            ->with(Mockery::on(fn (array $datos) => ! array_key_exists('id_rol', $datos)
                && ! array_key_exists('estado_ciudadano', $datos)))
            ->andReturn(new Ciudadano);
    });

    $this->post(route('registro.store'), formularioRegistro([
        'id_rol' => config('nopad.rol_administrador_id'),
        'estado_ciudadano' => 1,
    ]))->assertRedirect(route('login'));
});

test('el teléfono es opcional', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')->once()->andReturn(new Ciudadano);
    });

    $this->post(route('registro.store'), formularioRegistro(['telefono_ciudadano' => '']))
        ->assertRedirect(route('login'))
        ->assertSessionHasNoErrors();
});

test('rechaza datos con formato inválido sin llamar al servicio', function (array $cambios, string $campo, string $mensaje) {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('registrar');
    });

    $this->from(route('registro.create'))
        ->post(route('registro.store'), formularioRegistro($cambios))
        ->assertRedirect(route('registro.create'))
        ->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'sin nombre' => [['nombre_ciudadano' => ''], 'nombre_ciudadano', 'Escribe tu nombre.'],
    'apellido muy largo' => [['apellido_ciudadano' => str_repeat('a', 81)], 'apellido_ciudadano', 'El apellido no puede tener más de 80 caracteres.'],
    'teléfono con letras' => [['telefono_ciudadano' => '300-ABC'], 'telefono_ciudadano', 'El teléfono solo puede tener números, espacios y un + al inicio.'],
    'email inválido' => [['email_ciudadano' => 'ana@'], 'email_ciudadano', 'Escribe un email válido.'],
    'contraseña corta' => [['contrasena_ciudadano' => 'abc', 'contrasena_ciudadano_confirmation' => 'abc'], 'contrasena_ciudadano', 'La contraseña debe tener al menos 8 caracteres.'],
    'contraseñas distintas' => [['contrasena_ciudadano_confirmation' => 'otra-clave'], 'contrasena_ciudadano', 'Las contraseñas no coinciden.'],
]);

test('un email repetido vuelve al formulario sin guardar las contraseñas', function () {
    $this->mock(CiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('registrar')->andThrow(ValidationException::withMessages([
            'email_ciudadano' => 'Este email ya está registrado por otro ciudadano.',
        ]));
    });

    $this->from(route('registro.create'))
        ->post(route('registro.store'), formularioRegistro())
        ->assertRedirect(route('registro.create'))
        ->assertSessionHasErrors(['email_ciudadano' => 'Este email ya está registrado por otro ciudadano.'])
        ->assertSessionHasInput('nombre_ciudadano', 'Ana');

    expect(session()->getOldInput())
        ->not->toHaveKey('contrasena_ciudadano')
        ->not->toHaveKey('contrasena_ciudadano_confirmation');
});

test('con sesión abierta, el registro redirige al panel', function () {
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('registro.create'))
        ->assertRedirect(route('panel'));
});
