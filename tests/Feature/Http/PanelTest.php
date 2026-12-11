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

test('el gestor y el administrador tienen enlace al reporte de solicitudes', function (string $rol) {
    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertSee('Reporte de solicitudes')
        ->assertSee('href="'.route('reportes.solicitudes.index').'" class="tarjeta-accion"', false);
})->with(['gestor', 'administrador']);

test('el ciudadano y el operativo no ven el enlace al reporte', function (string $rol) {
    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertDontSee('Reporte de solicitudes');
})->with(['ciudadano', 'operativo']);

test('el ciudadano tiene enlaces a sus solicitudes y a crear una nueva', function () {
    $this->actingAs(ciudadanoConRol('ciudadano'), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertSee('href="'.route('solicitudes.index').'" class="tarjeta-accion"', false)
        ->assertSee('href="'.route('solicitudes.create').'" class="tarjeta-accion"', false)
        ->assertSee('Abre una solicitud cerrada para calificarla.');
});

test('el operativo tiene un enlace a su bandeja de trámites', function () {
    $this->actingAs(ciudadanoConRol('operativo'), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertSee('href="'.route('operativo.tramites.index').'" class="tarjeta-accion"', false)
        ->assertSee('Los trámites que debe atender la empresa.');
});

test('el administrador tiene un enlace a las cuentas', function () {
    $this->actingAs(ciudadanoConRol('administrador'), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertSee('href="'.route('admin.ciudadanos.index').'" class="tarjeta-accion"', false)
        ->assertSee('Crea gestores y operativos, activa e inactiva cuentas.');
});

test('lo que aún no existe se muestra como Próximamente y sin enlace', function (string $rol, int $proximamente) {
    $html = $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->getContent();

    expect(substr_count($html, '<div class="tarjeta-accion proximamente">'))->toBe($proximamente)
        ->and(substr_count($html, '<em>Próximamente</em>'))->toBe($proximamente);
})->with([
    'ciudadano' => ['ciudadano', 1],
    'gestor' => ['gestor', 0],
    'operativo' => ['operativo', 0],
    'administrador' => ['administrador', 2],
]);

test('una cuenta sin rol válido ve el aviso y ninguna tarjeta', function () {
    $sinRol = ciudadanoConRol();
    $sinRol->id_rol = 999;

    $this->actingAs($sinRol, 'ciudadano')
        ->get(route('panel'))
        ->assertOk()
        ->assertSee('Tu cuenta no tiene un rol válido. Comunícate con el administrador.')
        ->assertDontSee('class="tarjetas"', false);
});

test('un ciudadano no ve las opciones de los otros roles', function () {
    $this->actingAs(ciudadanoConRol('ciudadano'), 'ciudadano')
        ->get(route('panel'))
        ->assertDontSee('Solicitudes pendientes')
        ->assertDontSee('Empresas recolectoras');
});
