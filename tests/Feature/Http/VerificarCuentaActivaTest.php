<?php

/*
|--------------------------------------------------------------------------
| Pruebas del middleware activa (App\Http\Middleware\VerificarCuentaActiva)
|--------------------------------------------------------------------------
|
| No usan MySQL: la cuenta con sesión es un modelo en memoria. Con sesión
| real, el guard vuelve a leer la cuenta de la base de datos en cada
| petición, así que una cuenta inactivada por el administrador se detecta en
| su siguiente clic.
|
|   php artisan test --filter=VerificarCuentaActivaTest
|
*/

use App\Models\Ciudadano;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware(['web', 'auth:ciudadano', 'activa'])
        ->get('/_prueba/con-cuenta-activa', fn () => 'zona con sesión');
});

/** Cuenta con sesión del rol indicado, ya inactivada. */
function cuentaInactiva(string $rol = 'ciudadano'): Ciudadano
{
    $cuenta = ciudadanoConRol($rol);
    $cuenta->estado_ciudadano = config('nopad.estado_inactivo');

    return $cuenta;
}

test('una cuenta activa pasa', function () {
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get('/_prueba/con-cuenta-activa')
        ->assertOk()
        ->assertSee('zona con sesión');
});

test('una cuenta inactiva pierde la sesión y vuelve al login con el aviso', function () {
    $this->actingAs(cuentaInactiva(), 'ciudadano')
        ->get('/_prueba/con-cuenta-activa')
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'email_ciudadano' => 'Tu cuenta está inactiva. Comunícate con el administrador.',
        ]);

    $this->assertGuest('ciudadano');
});

test('las rutas con sesión revisan la cuenta antes que el rol', function (string $rol, string $ruta) {
    $this->actingAs(cuentaInactiva($rol), 'ciudadano')
        ->get(route($ruta))
        ->assertRedirect(route('login'));

    $this->assertGuest('ciudadano');
})->with([
    'panel' => ['administrador', 'panel'],
    'ruta de otro rol' => ['gestor', 'admin.ciudadanos.index'],
]);
