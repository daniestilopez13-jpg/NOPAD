<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de LoginController (login y logout)
|--------------------------------------------------------------------------
|
| No usan MySQL: LoginService se reemplaza por un mock. Aquí se prueba lo que
| hace la capa web (rutas, LoginRequest, redirecciones y mensajes); las reglas
| del login ya las prueba LoginServiceTest.
|
|   php artisan test --filter=LoginTest
|
*/

use App\Models\Ciudadano;
use App\Services\LoginService;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

test('muestra el formulario de inicio de sesión', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Iniciar sesión')
        ->assertSee('name="email_ciudadano"', false)
        ->assertSee('name="_token"', false);
});

test('con credenciales válidas llama al servicio y va al panel', function () {
    $this->mock(LoginService::class, function (MockInterface $mock) {
        $mock->shouldReceive('login')
            ->once()
            ->with('ana.prueba@example.test', 'secreto123', '127.0.0.1')
            ->andReturn(new Ciudadano(['nombre_ciudadano' => 'Ana']));
    });

    $this->post(route('login.store'), [
        'email_ciudadano' => 'ana.prueba@example.test',
        'contrasena_ciudadano' => 'secreto123',
    ])
        ->assertRedirect(route('panel'))
        ->assertSessionHas('success', 'Bienvenido, Ana.');
});

test('sin email ni contraseña vuelve al formulario sin llamar al servicio', function () {
    $this->mock(LoginService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('login');
    });

    $this->from(route('login'))
        ->post(route('login.store'), [])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'email_ciudadano' => 'Escribe tu email.',
            'contrasena_ciudadano' => 'Escribe tu contraseña.',
        ]);
});

test('un email con formato inválido se rechaza', function () {
    $this->from(route('login'))
        ->post(route('login.store'), [
            'email_ciudadano' => 'no-es-un-email',
            'contrasena_ciudadano' => 'secreto123',
        ])
        ->assertSessionHasErrors(['email_ciudadano' => 'Escribe un email válido.']);
});

test('el error del servicio vuelve al formulario sin guardar la contraseña', function () {
    $this->mock(LoginService::class, function (MockInterface $mock) {
        $mock->shouldReceive('login')->andThrow(ValidationException::withMessages([
            'email_ciudadano' => 'El email o la contraseña son incorrectos.',
        ]));
    });

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email_ciudadano' => 'ana.prueba@example.test',
            'contrasena_ciudadano' => 'clave-equivocada',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email_ciudadano' => 'El email o la contraseña son incorrectos.'])
        ->assertSessionHasInput('email_ciudadano', 'ana.prueba@example.test');

    expect(session()->getOldInput())->not->toHaveKey('contrasena_ciudadano');
});

test('con sesión abierta, el login redirige al panel', function () {
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('login'))
        ->assertRedirect(route('panel'));
});

test('cerrar sesión llama al servicio y vuelve al login', function () {
    $this->mock(LoginService::class, function (MockInterface $mock) {
        $mock->shouldReceive('logout')->once();
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('logout'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('success', 'Cerraste sesión.');
});

test('cerrar sesión sin haber entrado manda al login', function () {
    $this->post(route('logout'))->assertRedirect(route('login'));
});

test('el cierre de sesión no acepta GET', function () {
    $this->mock(LoginService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('logout');
    });

    // GET /logout solo avisa cómo salir; la sesión se cierra únicamente con POST.
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get('/logout')
        ->assertRedirect(route('panel'))
        ->assertSessionHas('aviso', 'Para salir, usa el botón Cerrar sesión.');

    $this->assertAuthenticated('ciudadano');
});
