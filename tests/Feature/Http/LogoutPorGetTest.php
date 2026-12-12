<?php

/*
|--------------------------------------------------------------------------
| GET /logout (alguien escribe la dirección o abre un enlace)
|--------------------------------------------------------------------------
|
| La sesión solo se cierra con POST. GET únicamente avisa y redirige. Que no
| cierra la sesión también lo comprueba LoginTest.
|
| No usan MySQL: el ciudadano con sesión es un modelo en memoria.
|
|   php artisan test --filter=LogoutPorGetTest
|
*/

use App\Services\LoginService;
use Mockery\MockInterface;

test('con sesión abierta, el panel muestra cómo cerrar la sesión y sigue abierta', function () {
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->followingRedirects()
        ->get('/logout')
        ->assertOk()
        ->assertSee('Hola, Ana')
        ->assertSee('Para salir, usa el botón Cerrar sesión.');

    $this->assertAuthenticated('ciudadano');
});

test('sin sesión, el login avisa que no hay una sesión abierta', function () {
    $this->followingRedirects()
        ->get('/logout')
        ->assertOk()
        ->assertSee('name="contrasena_ciudadano"', false)
        ->assertSee('No tienes una sesión abierta.');
});

test('después de pasar por GET /logout, el login lleva al panel y no de vuelta a /logout', function () {
    $this->mock(LoginService::class, function (MockInterface $mock) {
        $mock->shouldReceive('login')->once()->andReturn(ciudadanoConRol());
    });

    $this->get('/logout')->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email_ciudadano' => 'ana.prueba@example.test',
        'contrasena_ciudadano' => 'ClaveDePrueba1',
    ])->assertRedirect(route('panel'));
});
