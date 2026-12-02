<?php

/*
|--------------------------------------------------------------------------
| Pruebas del middleware rol (App\Http\Middleware\VerificarRol)
|--------------------------------------------------------------------------
|
| No usan MySQL. Crean rutas temporales protegidas con el middleware.
|
|   php artisan test --filter=VerificarRolTest
|
*/

use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware(['web', 'auth:ciudadano'])->group(function () {
        Route::get('/_prueba/solo-admin', fn () => 'zona admin')->middleware('rol:administrador');
        Route::get('/_prueba/gestion', fn () => 'zona gestión')->middleware('rol:gestor,administrador');
    });
});

test('deja pasar al rol indicado', function () {
    $this->actingAs(ciudadanoConRol('administrador'), 'ciudadano')
        ->get('/_prueba/solo-admin')
        ->assertOk()
        ->assertSee('zona admin');
});

test('con varios roles deja pasar a cualquiera de ellos', function (string $rol) {
    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get('/_prueba/gestion')
        ->assertOk();
})->with(['gestor', 'administrador']);

test('otro rol va a la página 403 con el mensaje en español', function (string $rol) {
    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get('/_prueba/solo-admin')
        ->assertRedirect(route('error', 403))
        ->assertSessionHas('mensaje_error', 'No tienes permiso para entrar a esta sección.');
})->with(['ciudadano', 'gestor', 'operativo']);

test('sin sesión manda al login antes de revisar el rol', function () {
    $this->get('/_prueba/solo-admin')->assertRedirect(route('login'));
});
