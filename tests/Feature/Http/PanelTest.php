<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de PanelController (/panel según el rol)
|--------------------------------------------------------------------------
|
| No usan MySQL: el ciudadano con sesión es un modelo en memoria.
|
|   php artisan test --filter=PanelTest
|
*/

test('sin sesión, el panel manda al login', function () {
    $this->get(route('panel'))->assertRedirect(route('login'));
});

test('cada rol ve las opciones de su menú', function (string $rol, string $opcion) {
    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertSee('Hola, Ana')
        ->assertSee("Entraste como <strong>{$rol}</strong>", false)
        ->assertSee($opcion)
        ->assertSee('Cerrar sesión');
})->with([
    'ciudadano' => ['ciudadano', 'Mis solicitudes'],
    'gestor' => ['gestor', 'Solicitudes pendientes'],
    'operativo' => ['operativo', 'Trámites asignados y en ejecución'],
    'administrador' => ['administrador', 'Empresas recolectoras'],
]);

test('el gestor tiene enlaces a su bandeja por estado', function () {
    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertSee(route('gestion.solicitudes.index'), false)
        ->assertSee(route('gestion.solicitudes.index', ['estado' => 'en_proceso']), false)
        ->assertSee(route('gestion.solicitudes.index', ['estado' => 'atendida']), false);
});

test('un ciudadano no ve las opciones de los otros roles', function () {
    $this->actingAs(ciudadanoConRol('ciudadano'), 'ciudadano')
        ->get(route('panel'))
        ->assertDontSee('Solicitudes pendientes')
        ->assertDontSee('Empresas recolectoras');
});
