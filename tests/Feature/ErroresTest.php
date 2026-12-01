<?php

/*
|--------------------------------------------------------------------------
| Pruebas del control de errores (bootstrap/app.php + ErrorController)
|--------------------------------------------------------------------------
|
| No usan MySQL. Crean rutas temporales que lanzan excepciones y comprueban
| a dónde las envía la aplicación.
|
|   php artisan test --filter=Errores
|
| Nota: tests/Pest.php ya aplica el TestCase de Laravel a la carpeta Feature,
| por eso este archivo no lleva uses(TestCase::class).
|
*/

use App\Models\Solicitud;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    // Rutas temporales (con el grupo web, que trae la sesión) que lanzan cada excepción.
    Route::middleware('web')->group(function () {
        Route::get('/_prueba/403', fn () => throw new AuthorizationException('No tienes permiso para realizar esta acción.'));
        Route::get('/_prueba/404', fn () => throw (new ModelNotFoundException)->setModel(Solicitud::class, [99]));
        Route::get('/_prueba/500', fn () => throw new RuntimeException('detalle secreto interno'));
        Route::get('/_prueba/validacion', fn () => throw ValidationException::withMessages(['campo' => 'Dato inválido.']));
    });
});

test('la página de error muestra el código y el título', function () {
    $this->get('/error/404')
        ->assertStatus(404)
        ->assertSee('Página no encontrada');
});

test('un código desconocido se muestra como 404', function () {
    $this->get('/error/999')->assertStatus(404);
});

test('un 4xx que no está en la tabla se muestra como 400', function () {
    $this->get('/error/422')->assertStatus(400);
});

test('una URL que no existe redirige a /error/404', function () {
    $this->get('/no-existe')->assertRedirect(route('error', 404));
});

test('una AuthorizationException va a /error/403 con su mensaje en español', function () {
    $this->get('/_prueba/403')
        ->assertRedirect(route('error', 403))
        ->assertSessionHas('mensaje_error', 'No tienes permiso para realizar esta acción.');
});

test('la página 403 muestra el mensaje que deja la regla del Service', function () {
    $this->withSession(['mensaje_error' => 'Solo quien creó la solicitud puede calificarla.'])
        ->get('/error/403')
        ->assertStatus(403)
        ->assertSee('Solo quien creó la solicitud puede calificarla.');
});

test('un ModelNotFoundException se muestra como 404', function () {
    $this->get('/_prueba/404')->assertRedirect(route('error', 404));
});

test('un error 500 no revela el mensaje real y da una referencia', function () {
    Log::spy();

    $this->get('/_prueba/500')
        ->assertRedirect(route('error', 500))
        ->assertSessionHas('referencia')
        ->assertSessionMissing('mensaje_error');

    // El detalle real queda en el log.
    Log::shouldHaveReceived('error')->atLeast()->once();

    // La página solo muestra el texto genérico y la referencia.
    $this->withSession(['referencia' => 'ABCD1234'])
        ->get('/error/500')
        ->assertStatus(500)
        ->assertSee('ABCD1234')
        ->assertDontSee('detalle secreto interno');
});

test('los errores de validación no pasan por la página de error', function () {
    $this->from('/formulario')
        ->get('/_prueba/validacion')
        ->assertRedirect('/formulario')
        ->assertSessionHasErrors('campo');
});

test('las peticiones JSON siguen recibiendo JSON', function () {
    $this->getJson('/_prueba/403')
        ->assertStatus(403)
        ->assertJsonStructure(['message']);
});
