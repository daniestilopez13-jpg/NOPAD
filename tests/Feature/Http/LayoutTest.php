<?php

/*
|--------------------------------------------------------------------------
| Barra superior del layout (layouts/app.blade.php)
|--------------------------------------------------------------------------
|
| No usan MySQL: el ciudadano con sesión es un modelo en memoria.
|
|   php artisan test --filter=LayoutTest
|
*/

test('sin sesión, la marca lleva al inicio y la barra ofrece registrarse', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<a class="marca" href="'.url('/').'">NOPAD</a>', false)
        ->assertSee(route('registro.create'), false)
        ->assertDontSee('Cerrar sesión');
});

test('en el registro, la barra ofrece iniciar sesión', function () {
    $this->get(route('registro.create'))
        ->assertOk()
        ->assertSee('href="'.route('login').'"', false);
});

test('con sesión, la barra muestra el nombre, el rol y cerrar sesión', function () {
    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertSee('<a class="marca" href="'.route('panel').'">NOPAD</a>', false)
        ->assertSee('· gestor')
        ->assertSee('Cerrar sesión')
        ->assertDontSee('Registrarme');
});
