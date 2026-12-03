<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de CalificacionController (calificación del ciudadano)
|--------------------------------------------------------------------------
|
| No usan MySQL: los Services se reemplazan por mocks y el ciudadano con
| sesión es un modelo en memoria (id 99). Las reglas de negocio (dueño,
| solicitud cerrada, una sola calificación) ya las prueban los tests de
| CalificacionServicioService.
|
| Requieren la ruta solicitudes.calificacion.store en routes/web.php.
|
|   php artisan test --filter=CalificacionTest
|
*/

use App\Models\CalificacionServicio;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Services\CalificacionServicioService;
use App\Services\EvidenciasCiudadanoService;
use App\Services\SolicitudService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

beforeEach(function () {
    // El detalle de la solicitud pide el peso de las fotos guardadas.
    $this->mock(EvidenciasCiudadanoService::class, function (MockInterface $mock) {
        $mock->shouldReceive('bytesGuardados')->andReturn(0)->byDefault();
    });
});

/** Solicitud en memoria (del ciudadano 99) con las relaciones que usa el detalle. */
function solicitudCerradaVista(string $estado = 'cerrada', ?CalificacionServicio $calificacion = null): Solicitud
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
        'estado_solicitud' => $estado,
    ]);

    $solicitud->setRelation('residuo', (new Residuo)->forceFill(['nombre_tipo_residuo' => 'Ordinarios']));
    $solicitud->setRelation('evidencias', new Collection);
    $solicitud->setRelation('tramites', new Collection);
    $solicitud->setRelation('calificacion', $calificacion);

    return $solicitud;
}

/** Una calificación en memoria. */
function calificacionVista(int $puntuacion = 4, ?string $comentario = 'Muy buen servicio'): CalificacionServicio
{
    return (new CalificacionServicio)->forceFill([
        'id_solicitud' => 5,
        'puntuacion' => $puntuacion,
        'comentario' => $comentario,
        'fecha_calificacion' => '2026-12-02',
    ]);
}

/** Hace que el detalle de la solicitud 5 devuelva la solicitud indicada. */
function detalleDevuelve(Solicitud $solicitud): void
{
    test()->mock(SolicitudService::class, function (MockInterface $mock) use ($solicitud) {
        $mock->shouldReceive('obtenerDelCiudadano')->with(5, 99)->andReturn($solicitud);
    });
}

// ---------------------------------------------------------------------------
// Acceso
// ---------------------------------------------------------------------------

test('sin sesión, calificar manda al login', function () {
    $this->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => 4])
        ->assertRedirect(route('login'));
});

test('otros roles no pueden calificar (403)', function (string $rol) {
    $this->mock(CalificacionServicioService::class)->shouldNotReceive('calificar');

    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => 4])
        ->assertRedirect(route('error', 403));
})->with(['gestor', 'operativo', 'administrador']);

test('un id que no es número no existe (404)', function () {
    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post('/solicitudes/abc/calificacion', ['puntuacion' => 4])
        ->assertRedirect(route('error', 404));
});

// ---------------------------------------------------------------------------
// calificar
// ---------------------------------------------------------------------------

test('califica con el ciudadano de la sesión y vuelve al detalle con el aviso', function () {
    $this->mock(CalificacionServicioService::class, function (MockInterface $mock) {
        $mock->shouldReceive('calificar')->once()
            ->withArgs(fn (int $id, int $idCiudadano, array $datos) => $id === 5
                && $idCiudadano === 99                                    // sale de la sesión
                && (int) $datos['puntuacion'] === 4
                && $datos['comentario'] === 'Muy buen servicio')
            ->andReturn(new CalificacionServicio);
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), [
            'puntuacion' => 4,
            'comentario' => 'Muy buen servicio',
        ])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHas('success', 'Gracias por calificar el servicio.');
});

test('el comentario es opcional: vacío o ausente llega al Service como NULL o sin definir', function (array $datos) {
    $this->mock(CalificacionServicioService::class, function (MockInterface $mock) {
        $mock->shouldReceive('calificar')->once()
            ->withArgs(fn (int $id, int $idCiudadano, array $d) => empty($d['comentario']))
            ->andReturn(new CalificacionServicio);
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), $datos)
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasNoErrors();
})->with([
    'comentario vacío' => [['puntuacion' => 5, 'comentario' => '']],
    'sin comentario' => [['puntuacion' => 5]],
]);

test('el formulario ignora el ciudadano y la fecha que se intenten enviar', function () {
    $this->mock(CalificacionServicioService::class, function (MockInterface $mock) {
        $mock->shouldReceive('calificar')->once()
            ->withArgs(fn (int $id, int $idCiudadano, array $datos) => $id === 5
                && $idCiudadano === 99
                && array_diff(array_keys($datos), ['puntuacion', 'comentario']) === [])
            ->andReturn(new CalificacionServicio);
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), [
            'puntuacion' => 3,
            'id_ciudadano' => 1,
            'id_solicitud' => 77,
            'fecha_calificacion' => '2020-01-01',
        ])
        ->assertRedirect(route('solicitudes.show', 5));
});

test('rechaza datos inválidos y vuelve al formulario sin llamar al Service', function (array $datos, string $mensaje) {
    $this->mock(CalificacionServicioService::class)->shouldNotReceive('calificar');

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.show', 5))
        ->post(route('solicitudes.calificacion.store', 5), $datos)
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasErrors(['puntuacion' => $mensaje]);
})->with([
    'sin puntuación' => [[], 'Elige una puntuación.'],
    'puntuación vacía' => [['puntuacion' => ''], 'Elige una puntuación.'],
    'cero' => [['puntuacion' => 0], 'La puntuación debe estar entre 1 y 5.'],
    'seis' => [['puntuacion' => 6], 'La puntuación debe estar entre 1 y 5.'],
    'negativa' => [['puntuacion' => -1], 'La puntuación debe estar entre 1 y 5.'],
    'letras' => [['puntuacion' => 'abc'], 'La puntuación debe estar entre 1 y 5.'],
    'decimal' => [['puntuacion' => '4.5'], 'La puntuación debe estar entre 1 y 5.'],
]);

test('acepta los dos extremos de la puntuación: 1 y 5', function (int $puntuacion) {
    $this->mock(CalificacionServicioService::class, function (MockInterface $mock) {
        $mock->shouldReceive('calificar')->once()->andReturn(new CalificacionServicio);
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => $puntuacion])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasNoErrors();
})->with([1, 5]);

test('rechaza un comentario de 301 caracteres', function () {
    $this->mock(CalificacionServicioService::class)->shouldNotReceive('calificar');

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.show', 5))
        ->post(route('solicitudes.calificacion.store', 5), [
            'puntuacion' => 4,
            'comentario' => str_repeat('a', 301),
        ])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasErrors(['comentario' => 'El comentario no puede tener más de 300 caracteres.']);
});

test('acepta un comentario de exactamente 300 caracteres', function () {
    $this->mock(CalificacionServicioService::class, function (MockInterface $mock) {
        $mock->shouldReceive('calificar')->once()->andReturn(new CalificacionServicio);
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), [
            'puntuacion' => 4,
            'comentario' => str_repeat('a', 300),
        ])
        ->assertSessionHasNoErrors();
});

// ---------------------------------------------------------------------------
// Errores que llegan desde el Service
// ---------------------------------------------------------------------------

test('si la solicitud ya fue calificada, vuelve al detalle con el error', function () {
    $this->mock(CalificacionServicioService::class, function (MockInterface $mock) {
        $mock->shouldReceive('calificar')->andThrow(ValidationException::withMessages([
            'id_solicitud' => 'Esta solicitud ya fue calificada.',
        ]));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->from(route('solicitudes.show', 5))
        ->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => 4])
        ->assertRedirect(route('solicitudes.show', 5))
        ->assertSessionHasErrors(['id_solicitud' => 'Esta solicitud ya fue calificada.']);
});

test('si la solicitud es de otro ciudadano, responde 403', function () {
    $this->mock(CalificacionServicioService::class, function (MockInterface $mock) {
        $mock->shouldReceive('calificar')
            ->andThrow(new AuthorizationException('Solo quien creó la solicitud puede calificarla.'));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => 4])
        ->assertRedirect(route('error', 403));
});

test('si la solicitud no existe, responde 404', function () {
    $this->mock(CalificacionServicioService::class, function (MockInterface $mock) {
        $mock->shouldReceive('calificar')
            ->andThrow((new ModelNotFoundException)->setModel(Solicitud::class, [5]));
    });

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->post(route('solicitudes.calificacion.store', 5), ['puntuacion' => 4])
        ->assertRedirect(route('error', 404));
});

// ---------------------------------------------------------------------------
// Lo que muestra el detalle de la solicitud
// ---------------------------------------------------------------------------

test('una solicitud cerrada sin calificar muestra el formulario con las 5 opciones', function () {
    detalleDevuelve(solicitudCerradaVista());

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Calificación del servicio')
        ->assertSee('action="'.route('solicitudes.calificacion.store', 5).'"', false)
        ->assertSee('name="puntuacion" value="1"', false)
        ->assertSee('name="puntuacion" value="5"', false)
        ->assertSee('name="comentario"', false)
        ->assertSee('maxlength="300"', false)
        ->assertSee('Enviar calificación');
});

test('una solicitud cerrada ya calificada muestra la calificación y no el formulario', function () {
    detalleDevuelve(solicitudCerradaVista('cerrada', calificacionVista(4, 'Muy buen servicio')));

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Calificación del servicio')
        ->assertSee('★★★★☆', false)
        ->assertSee('4 de 5')
        ->assertSee('Muy buen servicio')
        ->assertSee('02/12/2026')
        ->assertDontSee('name="puntuacion"', false)
        ->assertDontSee('Enviar calificación');
});

test('una calificación sin comentario dice "Sin comentario"', function () {
    detalleDevuelve(solicitudCerradaVista('cerrada', calificacionVista(5, null)));

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertSee('★★★★★', false)
        ->assertSee('Sin comentario');
});

test('el comentario se muestra como texto, sin ejecutar HTML', function () {
    $malicioso = '<script>alert("x")</script>';
    detalleDevuelve(solicitudCerradaVista('cerrada', calificacionVista(3, $malicioso)));

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertDontSee($malicioso, false)
        ->assertSee(e($malicioso), false);
});

test('una solicitud que no está cerrada no muestra nada de calificación', function (string $estado) {
    detalleDevuelve(solicitudCerradaVista($estado));

    $this->actingAs(ciudadanoConRol(), 'ciudadano')
        ->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertDontSee('Calificación del servicio')
        ->assertDontSee('name="puntuacion"', false);
})->with(['pendiente', 'en_proceso', 'atendida', 'cancelada']);

test('tras un error, el formulario conserva la puntuación y el comentario escritos', function () {
    detalleDevuelve(solicitudCerradaVista());
    $this->mock(CalificacionServicioService::class)->shouldNotReceive('calificar');

    $sesion = $this->actingAs(ciudadanoConRol(), 'ciudadano');

    // Primero se envía con un comentario demasiado largo...
    $sesion->from(route('solicitudes.show', 5))
        ->post(route('solicitudes.calificacion.store', 5), [
            'puntuacion' => 3,
            'comentario' => str_repeat('a', 301),
        ])
        ->assertSessionHasErrors('comentario');

    // ...y al volver al detalle, la puntuación sigue marcada y el error se ve.
    $sesion->get(route('solicitudes.show', 5))
        ->assertOk()
        ->assertSee('value="3" checked', false)
        ->assertSee('El comentario no puede tener más de 300 caracteres.');
});
