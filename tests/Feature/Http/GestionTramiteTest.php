<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de GestionTramiteController (asignar y reasignar)
|--------------------------------------------------------------------------
|
| No usan MySQL: TramiteService se reemplaza por un mock y el gestor con
| sesión es un modelo en memoria (id 99). Las reglas de negocio ya las
| prueba TramiteServiceTest.
|
|   php artisan test --filter=GestionTramiteTest
|
*/

use App\Models\Tramite;
use App\Services\TramiteService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

/** Trámite que devuelve el Service (solo importa a qué solicitud pertenece). */
function tramiteDevuelto(): Tramite
{
    return (new Tramite)->forceFill(['id_tramite' => 7, 'id_solicitud' => 5, 'estado_tramite' => 'asignado']);
}

// ---------------------------------------------------------------------------
// Asignar (POST /gestion/solicitudes/{id}/tramites)
// ---------------------------------------------------------------------------

test('asigna la solicitud a la empresa elegida con el id del gestor de la sesión', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('asignar')->once()
            ->with(5, 99, 3, ['observaciones' => 'Esquina norte', 'fecha_limite' => '2026-12-02T10:00'])
            ->andReturn(tramiteDevuelto());
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->post(route('gestion.tramites.store', 5), [
            'id_empresas' => '3',
            'observaciones' => 'Esquina norte',
            'fecha_limite' => '2026-12-02T10:00',
            // Aunque el formulario mande otro gestor, se usa el de la sesión.
            'id_gestor' => 1,
            'id_ciudadano' => 1,
        ])
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHas('success', 'La solicitud quedó asignada a la empresa.');
});

test('sin empresa elegida le pasa null al Service (usa la de por defecto)', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('asignar')->once()
            ->with(5, 99, null, ['observaciones' => null, 'fecha_limite' => null])
            ->andReturn(tramiteDevuelto());
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->post(route('gestion.tramites.store', 5), [
            'id_empresas' => '',
            'observaciones' => '',
            'fecha_limite' => '',
        ])
        ->assertRedirect(route('gestion.solicitudes.show', 5));
});

test('rechaza el formulario de asignar sin llamar al Service', function (array $datos, string $campo, string $mensaje) {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('asignar');
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->from(route('gestion.solicitudes.show', 5))
        ->post(route('gestion.tramites.store', 5), $datos)
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'empresa que no es número' => [['id_empresas' => 'abc'], 'id_empresas', 'Elige una empresa de la lista.'],
    'observaciones largas' => [['observaciones' => str_repeat('a', 501)], 'observaciones', 'Las observaciones no pueden tener más de 500 caracteres.'],
    'fecha inválida' => [['fecha_limite' => 'mañana'], 'fecha_limite', 'Escribe una fecha límite válida.'],
]);

test('si el Service no deja asignar, vuelve al detalle con el mensaje', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('asignar')->andThrow(ValidationException::withMessages([
            'id_empresas' => 'La empresa no recolecta este tipo de residuo.',
        ]));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->from(route('gestion.solicitudes.show', 5))
        ->post(route('gestion.tramites.store', 5), ['id_empresas' => 2])
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHasErrors(['id_empresas' => 'La empresa no recolecta este tipo de residuo.']);
});

test('otros roles no pueden asignar (403)', function (string $rol) {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('asignar');
    });

    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->post(route('gestion.tramites.store', 5), ['id_empresas' => 1])
        ->assertRedirect(route('error', 403));
})->with(['ciudadano', 'operativo', 'administrador']);

// ---------------------------------------------------------------------------
// Reasignar (PUT /gestion/tramites/{id})
// ---------------------------------------------------------------------------

test('reasigna el trámite y vuelve al detalle de su solicitud', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('reasignar')->once()->with(7, 99, 3, 'Error de digitación')
            ->andReturn(tramiteDevuelto());
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->put(route('gestion.tramites.update', 7), [
            'id_empresas' => '3',
            'observaciones' => 'Error de digitación',
        ])
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHas('success', 'El trámite pasó a la empresa nueva.');
});

test('rechaza el formulario de reasignar sin llamar al Service', function (array $datos, string $campo, string $mensaje) {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('reasignar');
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->from(route('gestion.solicitudes.show', 5))
        ->put(route('gestion.tramites.update', 7), $datos)
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'sin empresa' => [['id_empresas' => ''], 'id_empresas', 'Elige la empresa nueva.'],
    'empresa que no es número' => [['id_empresas' => 'abc'], 'id_empresas', 'Elige una empresa de la lista.'],
    'observaciones largas' => [['id_empresas' => 3, 'observaciones' => str_repeat('a', 501)], 'observaciones', 'Las observaciones no pueden tener más de 500 caracteres.'],
]);

test('si el Service no deja reasignar, vuelve al detalle con el mensaje', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('reasignar')->andThrow(ValidationException::withMessages([
            'estado_tramite' => 'Solo se puede reasignar un trámite asignado o en ejecución.',
        ]));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->from(route('gestion.solicitudes.show', 5))
        ->put(route('gestion.tramites.update', 7), ['id_empresas' => 3])
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHasErrors(['estado_tramite' => 'Solo se puede reasignar un trámite asignado o en ejecución.']);
});

test('si el Service niega el permiso al reasignar, lleva a 403', function () {
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('reasignar')
            ->andThrow(new AuthorizationException('No tienes permiso para realizar esta acción.'));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->put(route('gestion.tramites.update', 7), ['id_empresas' => 3])
        ->assertRedirect(route('error', 403));
});
