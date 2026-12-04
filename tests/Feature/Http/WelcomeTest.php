<?php

/*
|--------------------------------------------------------------------------
| Página de inicio (GET /, vista welcome)
|--------------------------------------------------------------------------
|
| No usan MySQL: el ciudadano con sesión es un modelo en memoria.
|
|   php artisan test --filter=WelcomeTest
|
*/

test('sin sesión muestra qué es NOPAD y los botones para entrar o registrarse', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('<title>Inicio | NOPAD</title>', false)
        ->assertSee('Reporta residuos en Chapinero y sigue su recolección')
        ->assertSee('href="'.route('login').'" class="boton claro">Iniciar sesión</a>', false)
        ->assertSee('href="'.route('registro.create').'" class="boton secundario">Registrarme</a>', false)
        ->assertDontSee('Ir a mi panel');
});

test('muestra a quién sirve, cómo funciona y el pie', function () {
    $this->get('/')
        ->assertOk()
        ->assertSeeInOrder(['¿A quién sirve?', 'Ciudadano', 'Gestor', 'Operativo', 'Administrador'])
        ->assertSeeInOrder(['Cómo funciona', 'Reportas', 'Se asigna una empresa', 'Se recoge', 'Calificas el servicio'])
        ->assertSee('NOPAD · Proyecto SENA ADSO · Localidad de Chapinero (5 UPZ)');
});

test('con sesión ofrece ir al panel en lugar de iniciar sesión', function () {
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get('/')
        ->assertOk()
        ->assertSee('href="'.route('panel').'" class="boton claro">Ir a mi panel</a>', false)
        ->assertDontSee('Registrarme');
});

test('usa el layout de NOPAD y no carga Vite ni Tailwind', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('<a class="marca" href="'.url('/').'">NOPAD</a>', false)
        ->assertDontSee('/build/assets/', false)
        ->assertDontSee('@vite', false)
        ->assertDontSee('tailwind', false)
        ->assertDontSee('Laravel', false);
});
