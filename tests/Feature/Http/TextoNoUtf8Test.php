<?php

/*
|--------------------------------------------------------------------------
| Texto mal codificado (no UTF-8) en los formularios
|--------------------------------------------------------------------------
|
| MySQL rechaza guardar un texto que no es UTF-8, y eso terminaba en un error
| 500. Ahora cada Form Request lo detecta y devuelve un error en el campo.
|
| No usan MySQL: la validación detiene la petición antes de llegar al Service.
|
|   php artisan test --filter=TextoNoUtf8Test
|
*/

dataset('campos de texto libre', [
    'registro: nombre' => [null, 'POST', '/registro', 'nombre_ciudadano'],
    'registro: apellido' => [null, 'POST', '/registro', 'apellido_ciudadano'],
    'crear personal: nombre' => ['administrador', 'POST', '/admin/ciudadanos', 'nombre_ciudadano'],
    'crear personal: apellido' => ['administrador', 'POST', '/admin/ciudadanos', 'apellido_ciudadano'],
    'crear solicitud: dirección' => ['ciudadano', 'POST', '/solicitudes', 'direccion'],
    'crear solicitud: descripción' => ['ciudadano', 'POST', '/solicitudes', 'descripcion'],
    'editar solicitud: dirección' => ['ciudadano', 'PUT', '/solicitudes/5', 'direccion'],
    'editar solicitud: descripción' => ['ciudadano', 'PUT', '/solicitudes/5', 'descripcion'],
    'calificación: comentario' => ['ciudadano', 'POST', '/solicitudes/5/calificacion', 'comentario'],
    'foto del trámite: descripción' => ['operativo', 'POST', '/operativo/tramites/7/evidencias', 'descripcion'],
    'asignar trámite: observaciones' => ['gestor', 'POST', '/gestion/solicitudes/5/tramites', 'observaciones'],
    'reasignar trámite: observaciones' => ['gestor', 'PUT', '/gestion/tramites/7', 'observaciones'],
]);

test('rechaza el texto que no es UTF-8 con un error en el campo', function (?string $rol, string $metodo, string $url, string $campo) {
    if ($rol !== null) {
        $this->actingAs(ciudadanoConRol($rol), 'ciudadano');
    }

    // "\xE9" es la é en Latin-1: un byte suelto que no existe en UTF-8.
    $this->call($metodo, $url, [$campo => "Jos\xE9"])
        ->assertRedirect()
        ->assertSessionHasErrors([$campo => 'El texto tiene caracteres no válidos. Escríbelo de nuevo.']);
})->with('campos de texto libre');

test('acepta tildes, eñes y emojis bien escritos', function (?string $rol, string $metodo, string $url, string $campo) {
    if ($rol !== null) {
        $this->actingAs(ciudadanoConRol($rol), 'ciudadano');
    }

    // Se envía otro campo mal a propósito para que la petición no llegue al Service.
    $this->call($metodo, $url, [$campo => 'José Ñáñez 😀', 'id_empresas' => 'x'])
        ->assertRedirect()
        ->assertSessionHasErrors()
        ->assertSessionDoesntHaveErrors([$campo]);
})->with('campos de texto libre');

test('el formulario vuelve a mostrarse con el error después de un texto mal codificado', function () {
    $this->from(route('registro.create'))
        ->followingRedirects()
        ->post(route('registro.store'), ['nombre_ciudadano' => "Jos\xE9"])
        ->assertOk()
        ->assertSee('El texto tiene caracteres no válidos. Escríbelo de nuevo.');
});
