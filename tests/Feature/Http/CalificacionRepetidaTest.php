<?php

/*
|--------------------------------------------------------------------------
| Doble clic en "Enviar calificación"
|--------------------------------------------------------------------------
|
| Las dos peticiones pasan la revisión del Service antes de que alguna guarde,
| y la segunda choca con la restricción UNIQUE de t_calificacion_servicio.
|
| No usan MySQL: el CalificacionServicioService es el real y los repositorios
| se reemplazan por mocks; el ciudadano con sesión es un modelo en memoria (id 99).
|
|   php artisan test --filter=CalificacionRepetidaTest
|
*/

use App\Models\CalificacionServicio;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Repositories\Contracts\CalificacionServicioRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Services\EvidenciasCiudadanoService;
use App\Services\SolicitudService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Mockery\MockInterface;

/** Solicitud 5, cerrada y del ciudadano 99, con las relaciones que usa el detalle. */
function solicitudYaCalificada(): Solicitud
{
    $solicitud = (new Solicitud)->forceFill([
        'id_solicitud' => 5,
        'id_ciudadano' => 99,
        'id_residuo' => 1,
        'fecha_reporte' => '2026-12-01',
        'hora_reporte' => '08:30:00',
        'direccion' => 'Calle 60 # 5-10',
        'upz' => 'Chapinero',
        'prioridad' => 'media',
        'estado_solicitud' => config('nopad.estado_solicitud.cerrada'),
    ]);

    $solicitud->setRelation('residuo', (new Residuo)->forceFill(['nombre_tipo_residuo' => 'Ordinarios']));
    $solicitud->setRelation('evidencias', new Collection);
    $solicitud->setRelation('tramites', new Collection);
    $solicitud->setRelation('calificacion', (new CalificacionServicio)->forceFill([
        'id_solicitud' => 5,
        'puntuacion' => 4,
        'comentario' => 'Primer envío',
        'fecha_calificacion' => '2026-12-02',
    ]));

    return $solicitud;
}

/** Error que da MySQL cuando la solicitud ya tiene una calificación guardada. */
function calificacionDuplicada(): UniqueConstraintViolationException
{
    return new UniqueConstraintViolationException(
        'mysql', 'INSERT INTO t_calificacion_servicio', [], new Exception('Duplicate entry', 23000),
    );
}

/** La solicitud aún figura sin calificar, pero al guardar la base de datos lanza $error. */
function guardarCalificacionFalla(QueryException $error): void
{
    test()->mock(SolicitudRepositoryInterface::class, function (MockInterface $mock) {
        $mock->shouldReceive('find')->with(5)->andReturn(solicitudYaCalificada());
    });
    test()->mock(CalificacionServicioRepositoryInterface::class, function (MockInterface $mock) use ($error) {
        $mock->shouldReceive('existeParaSolicitud')->with(5)->andReturnFalse();
        $mock->shouldReceive('create')->once()->andThrow($error);
    });
}

test('el segundo envío simultáneo vuelve al detalle con el error, sin 500', function () {
    guardarCalificacionFalla(calificacionDuplicada());

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.show', 5))
        ->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => 4])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasErrors(['id_solicitud' => 'Esta solicitud ya fue calificada.']);
});

test('otro fallo de la base de datos al calificar sigue siendo un error 500', function () {
    guardarCalificacionFalla(new QueryException(
        'mysql', 'INSERT INTO t_calificacion_servicio', [], new Exception('Conexión perdida'),
    ));

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => 4])
        ->assertRedirect(route('error', 500));
});

test('el aviso se ve junto a la calificación que sí se guardó', function () {
    guardarCalificacionFalla(calificacionDuplicada());
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('bytesGuardados')->andReturn(0);
    });
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtenerDelCiudadano')->with(5, 99)->andReturn(solicitudYaCalificada());
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.show', 5))
        ->followingRedirects()
        ->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => 4])
        ->assertOk()
        ->assertSeeInOrder(['Esta solicitud ya fue calificada.', 'Primer envío'])
        ->assertDontSee('Enviar calificación');
});
