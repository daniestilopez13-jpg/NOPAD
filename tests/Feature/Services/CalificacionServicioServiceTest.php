<?php

/*
|--------------------------------------------------------------------------
| Pruebas del CalificacionServicioService
|--------------------------------------------------------------------------
|
| No usan MySQL: los repositorios se reemplazan por mocks.
|
| El reloj se congela en 2026-11-28 12:00:00 (Carbon::setTestNow) para
| comprobar la fecha de la calificación.
|
|   php artisan test --filter=CalificacionServicioService
|
*/

use App\Models\CalificacionServicio;
use App\Models\Solicitud;
use App\Repositories\Contracts\CalificacionServicioRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Services\CalificacionServicioService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

// Arranca Laravel en cada prueba (config(), DB, modelos...).


beforeEach(function () {
    Carbon::setTestNow('2026-11-28 12:00:00');

    config([
        'nopad.calificacion_min' => 1,
        'nopad.calificacion_max' => 5,
        'nopad.calificacion_comentario_max' => 300,
    ]);
});

afterEach(function () {
    // Devuelve el reloj a la normalidad para no afectar otras pruebas.
    Carbon::setTestNow();
});

/** Una solicitud de prueba (id 5, del ciudadano 1); por defecto está cerrada. */
function solicitudCalificable(string $estado = 'cerrada'): Solicitud
{
    return (new Solicitud)->forceFill([
        'id_solicitud' => 5,
        'id_ciudadano' => 1,
        'estado_solicitud' => $estado,
    ]);
}

/** Repositorio de calificaciones simulado. Por defecto: la solicitud aún no está calificada. */
function mockCalificaciones(): CalificacionServicioRepositoryInterface&MockInterface
{
    $calificaciones = Mockery::mock(CalificacionServicioRepositoryInterface::class);
    $calificaciones->shouldReceive('existeParaSolicitud')->andReturnFalse()->byDefault();

    return $calificaciones;
}

/** Repositorio de solicitudes simulado. Por defecto: find(5) devuelve una solicitud cerrada del ciudadano 1. */
function mockSolicitudesCalificacion(): SolicitudRepositoryInterface&MockInterface
{
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('find')->with(5)->andReturnUsing(fn () => solicitudCalificable())->byDefault();

    return $solicitudes;
}

/** Servicio real con repositorios simulados; si no se pasa alguno, se usa uno por defecto. */
function servicioCalificaciones(
    ?CalificacionServicioRepositoryInterface $calificaciones = null,
    ?SolicitudRepositoryInterface $solicitudes = null,
): CalificacionServicioService {
    return new CalificacionServicioService(
        $calificaciones ?? mockCalificaciones(),
        $solicitudes ?? mockSolicitudesCalificacion(),
    );
}

/** Datos de una calificación de prueba: 4 estrellas y un comentario con espacios. */
function datosCalificacion(array $cambios = []): array
{
    return array_merge([
        'puntuacion' => 4,
        'comentario' => ' Muy buen servicio ',
    ], $cambios);
}

/** Ejecuta la acción y devuelve los errores de validación (vacío si no hubo ninguno). */
function erroresCalificacion(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

test('califica una solicitud cerrada', function () {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['id_solicitud'] === 5
            && $d['puntuacion'] === 4                                  // número entero
            && $d['comentario'] === 'Muy buen servicio'                // sin espacios
            && $d['fecha_calificacion'] === '2026-11-28')              // hoy
        ->andReturn(new CalificacionServicio);

    expect(servicioCalificaciones($calificaciones)->calificar(5, 1, datosCalificacion()))
        ->toBeInstanceOf(CalificacionServicio::class);
});

test('la puntuación enviada como texto se guarda como número entero', function () {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['puntuacion'] === 3)
        ->andReturn(new CalificacionServicio);

    servicioCalificaciones($calificaciones)->calificar(5, 1, datosCalificacion(['puntuacion' => ' 3 ']));
});

test('el comentario es opcional: vacío o ausente se guarda como NULL', function (array $datos) {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['comentario'] === null)
        ->andReturn(new CalificacionServicio);

    servicioCalificaciones($calificaciones)->calificar(5, 1, $datos);
})->with([
    'comentario vacío' => [['puntuacion' => 5, 'comentario' => '   ']],
    'sin comentario' => [['puntuacion' => 5]],
]);

test('solo el dueño de la solicitud puede calificarla (403)', function () {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldNotReceive('create');

    servicioCalificaciones($calificaciones)->calificar(5, 2, datosCalificacion());
})->throws(AuthorizationException::class, 'Solo quien creó la solicitud puede calificarla.');

test('no califica una solicitud que no está cerrada', function (string $estado) {
    $solicitudes = mockSolicitudesCalificacion();
    $solicitudes->shouldReceive('find')->with(5)->andReturn(solicitudCalificable($estado));

    $calificaciones = mockCalificaciones();
    $calificaciones->shouldNotReceive('create');

    $errores = erroresCalificacion(
        fn () => servicioCalificaciones($calificaciones, $solicitudes)->calificar(5, 1, datosCalificacion())
    );

    expect($errores)->toBe(['id_solicitud' => ['Solo se puede calificar una solicitud cerrada.']]);
})->with(['pendiente', 'en_proceso', 'atendida', 'cancelada']);

test('no califica dos veces la misma solicitud', function () {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldReceive('existeParaSolicitud')->with(5)->once()->andReturnTrue();
    $calificaciones->shouldNotReceive('create');

    $errores = erroresCalificacion(
        fn () => servicioCalificaciones($calificaciones)->calificar(5, 1, datosCalificacion())
    );

    expect($errores)->toBe(['id_solicitud' => ['Esta solicitud ya fue calificada.']]);
});

test('rechaza una puntuación fuera de 1 a 5, vacía o que no sea un número entero', function (mixed $puntuacion) {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldNotReceive('create');

    $errores = erroresCalificacion(
        fn () => servicioCalificaciones($calificaciones)->calificar(5, 1, datosCalificacion(['puntuacion' => $puntuacion]))
    );

    expect($errores)->toBe(['puntuacion' => ['La puntuación es obligatoria y debe estar entre 1 y 5.']]);
})->with([
    'cero' => [0],
    'seis' => [6],
    'negativa' => [-1],
    'texto vacío' => [''],
    'nula' => [null],
    'letras' => ['abc'],
    'decimal' => ['4.5'],
]);

test('acepta los dos extremos de la puntuación: 1 y 5', function (int $puntuacion) {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => $d['puntuacion'] === $puntuacion)
        ->andReturn(new CalificacionServicio);

    servicioCalificaciones($calificaciones)->calificar(5, 1, datosCalificacion(['puntuacion' => $puntuacion]));
})->with([1, 5]);

test('la puntuación es obligatoria aunque no se envíe', function () {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldNotReceive('create');

    $errores = erroresCalificacion(
        fn () => servicioCalificaciones($calificaciones)->calificar(5, 1, ['comentario' => 'Sin nota'])
    );

    expect($errores)->toBe(['puntuacion' => ['La puntuación es obligatoria y debe estar entre 1 y 5.']]);
});

test('rechaza un comentario de 301 caracteres', function () {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldNotReceive('create');

    $errores = erroresCalificacion(fn () => servicioCalificaciones($calificaciones)
        ->calificar(5, 1, datosCalificacion(['comentario' => str_repeat('a', 301)])));

    expect($errores)->toBe(['comentario' => ['El comentario no puede superar 300 caracteres.']]);
});

test('acepta un comentario de exactamente 300 caracteres', function () {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldReceive('create')->once()
        ->withArgs(fn (array $d) => mb_strlen($d['comentario']) === 300)
        ->andReturn(new CalificacionServicio);

    servicioCalificaciones($calificaciones)->calificar(5, 1, datosCalificacion(['comentario' => str_repeat('a', 300)]));
});

test('junta todos los errores en una sola excepción', function () {
    $solicitudes = mockSolicitudesCalificacion();
    $solicitudes->shouldReceive('find')->with(5)->andReturn(solicitudCalificable('pendiente'));

    $calificaciones = mockCalificaciones();
    $calificaciones->shouldNotReceive('create');

    $errores = erroresCalificacion(fn () => servicioCalificaciones($calificaciones, $solicitudes)
        ->calificar(5, 1, ['puntuacion' => 9, 'comentario' => str_repeat('a', 301)]));

    expect($errores)->toHaveKeys(['id_solicitud', 'puntuacion', 'comentario']);
});

test('al calificar lanza 404 si la solicitud no existe', function () {
    $solicitudes = mockSolicitudesCalificacion();
    $solicitudes->shouldReceive('find')->with(99)->andReturnNull();

    servicioCalificaciones(solicitudes: $solicitudes)->calificar(99, 1, datosCalificacion());
})->throws(ModelNotFoundException::class);

test('obtener devuelve la calificación de la solicitud', function () {
    $calificacion = new CalificacionServicio;
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldReceive('findBySolicitud')->with(5)->once()->andReturn($calificacion);

    expect(servicioCalificaciones($calificaciones)->obtener(5))->toBe($calificacion);
});

test('obtener lanza 404 si la solicitud aún no tiene calificación', function () {
    $calificaciones = mockCalificaciones();
    $calificaciones->shouldReceive('findBySolicitud')->with(5)->andReturnNull();

    servicioCalificaciones($calificaciones)->obtener(5);
})->throws(ModelNotFoundException::class);
