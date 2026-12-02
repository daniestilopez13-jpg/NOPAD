<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de EvidenciaCiudadanoController (fotos desde el detalle)
|--------------------------------------------------------------------------
|
| No usan MySQL: EvidenciasCiudadanoService se reemplaza por un mock.
| Los límites acumulados (fotos ya guardadas) los prueba EvidenciasCiudadanoLimitesTest.
|
|   php artisan test --filter=EvidenciaCiudadanoTest
|
*/

use App\Models\EvidenciasCiudadano;
use App\Services\EvidenciasCiudadanoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

test('sube las fotos de la solicitud con el ciudadano de la sesión', function () {
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregarVarias')->once()
            ->with(5, 99, Mockery::on(fn (array $archivos) => count($archivos) === 2), null)
            ->andReturn(new Collection([new EvidenciasCiudadano, new EvidenciasCiudadano]));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.evidencias.store', 5), [
            'archivos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHas('success', 'Se agregaron 2 fotos.');
});

test('sin fotos vuelve al detalle con el error', function () {
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('agregarVarias');
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.show', 5))
        ->post(route('solicitudes.evidencias.store', 5), [])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasErrors(['archivos' => 'Elige al menos una foto.']);
});

test('una foto que PHP no pudo recibir muestra el mensaje en español', function () {
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('agregarVarias');
    });

    // Simula lo que deja PHP cuando no puede crear el archivo temporal de la subida.
    $falla = new UploadedFile(
        UploadedFile::fake()->image('foto.jpg')->getPathname(),
        'foto.jpg',
        'image/jpeg',
        UPLOAD_ERR_CANT_WRITE,
        true,
    );

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.show', 5))
        ->post(route('solicitudes.evidencias.store', 5), ['archivos' => [$falla]])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasErrors(['archivos.0' => 'No se pudo subir una de las fotos. Inténtalo de nuevo.']);
});

test('el límite acumulado del Service vuelve al detalle con el mensaje', function () {
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregarVarias')->andThrow(ValidationException::withMessages([
            'archivo' => 'Una solicitud puede tener máximo 3 fotos. Ya tiene 2.',
        ]));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.show', 5))
        ->post(route('solicitudes.evidencias.store', 5), [
            'archivos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasErrors(['archivo' => 'Una solicitud puede tener máximo 3 fotos. Ya tiene 2.']);
});

test('subir fotos a la solicitud de otro ciudadano va a la página 403', function () {
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('agregarVarias')
            ->andThrow(new AuthorizationException('Solo quien creó la solicitud puede adjuntar evidencias.'));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.evidencias.store', 5), ['archivos' => [UploadedFile::fake()->image('a.jpg')]])
        ->assertRedirect(route('error', 403))
        ->assertSessionHas('mensaje_error', 'Solo quien creó la solicitud puede adjuntar evidencias.');
});

test('otros roles no pueden subir fotos de ciudadano (403)', function () {
    $this->actingAs(ciudadanoConRol('operativo'), 'ciudadano')
        ->post(route('solicitudes.evidencias.store', 5), ['archivos' => [UploadedFile::fake()->image('a.jpg')]])
        ->assertRedirect(route('error', 403));
});
