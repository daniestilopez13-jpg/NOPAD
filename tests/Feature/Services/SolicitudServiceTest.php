<?php

/*
|--------------------------------------------------------------------------
| Pruebas del SolicitudService
|--------------------------------------------------------------------------
|
| No usan MySQL: los repositorios se reemplazan por mocks.
|
| El reloj se congela en 2026-11-28 12:00:00 (Carbon::setTestNow) para que
| las fechas, las horas y la prioridad por antigüedad sean predecibles.
|
|   php artisan test --filter=SolicitudService
|
*/

use App\Models\Ciudadano;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Models\Tramite;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\ResiduoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use App\Services\SolicitudService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

// Arranca Laravel en cada prueba (config(), DB, modelos...).

beforeEach(function () {
    Carbon::setTestNow('2026-11-28 12:00:00');

    config([
        'nopad.estado_activo' => 1,
        'nopad.estado_inactivo' => 0,
        'nopad.rol_ciudadano_id' => 1,
        'nopad.rol_gestor_id' => 2,
        'nopad.solicitud_descripcion_max' => 250,
        'nopad.prioridad_baja_horas' => 12,
        'nopad.prioridad_media_horas' => 24,
        'nopad.residuo.ordinarios' => 'Ordinarios',
        'nopad.residuo.especiales' => 'Especiales',
        'nopad.upz_chapinero' => ['El Refugio', 'San Isidro-Patios', 'Pardo Rubio', 'Chicó Lago', 'Chapinero'],
    ]);
});

afterEach(function () {
    // Devuelve el reloj a la normalidad para no afectar otras pruebas.
    Carbon::setTestNow();
});

/** Una solicitud de prueba (pendiente, del ciudadano 1, residuo 1, con id 5). */
function solicitudPrueba(array $cambios = []): Solicitud
{
    return (new Solicitud)->forceFill(array_merge([
        'id_solicitud' => 5,
        'id_ciudadano' => 1,
        'id_residuo' => 1,
        'fecha_reporte' => '2026-11-28',
        'hora_reporte' => '08:00:00',
        'direccion' => 'Calle 1 # 2-3',
        'prioridad' => 'media',
        'estado_solicitud' => 'pendiente',
    ], $cambios));
}

/** Una solicitud reportada hace $horas horas (contadas desde el reloj congelado). */
function solicitudConAntiguedad(int $horas, string $prioridad = 'media', int $id = 5): Solicitud
{
    $inicio = Carbon::now()->subHours($horas);

    return solicitudPrueba([
        'id_solicitud' => $id,
        'fecha_reporte' => $inicio->toDateString(),
        'hora_reporte' => $inicio->format('H:i:s'),
        'prioridad' => $prioridad,
    ]);
}

/** Un ciudadano de prueba (por defecto: rol ciudadano y activo). */
function ciudadanoSolicitud(int $id, int $rol = 1, int $estado = 1): Ciudadano
{
    return (new Ciudadano)->forceFill([
        'id_ciudadano' => $id,
        'id_rol' => $rol,
        'estado_ciudadano' => $estado,
    ]);
}

/** Repositorio de solicitudes simulado. Por defecto: find(5) devuelve una solicitud pendiente del ciudadano 1. */
function mockSolicitudes(): SolicitudRepositoryInterface&MockInterface
{
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('find')->with(5)->andReturnUsing(fn () => solicitudPrueba())->byDefault();

    return $solicitudes;
}

/**
 * Repositorio de ciudadanos simulado. Por defecto:
 *   1 = ciudadano activo (dueño), 2 = gestor activo, 3 = otro ciudadano activo,
 *   6 = gestor INACTIVO. Cualquier otro id no existe.
 */
function mockCiudadanosSolicitud(): CiudadanoRepositoryInterface&MockInterface
{
    $mapa = [
        1 => ciudadanoSolicitud(1),
        2 => ciudadanoSolicitud(2, rol: 2),
        3 => ciudadanoSolicitud(3),
        6 => ciudadanoSolicitud(6, rol: 2, estado: 0),
    ];

    $ciudadanos = Mockery::mock(CiudadanoRepositoryInterface::class);
    $ciudadanos->shouldReceive('find')
        ->andReturnUsing(fn (int $id, array $relaciones = []) => $mapa[$id] ?? null)
        ->byDefault();

    return $ciudadanos;
}

/** Repositorio de residuos simulado. Por defecto: 1 = Ordinarios y 2 = Especiales. */
function mockResiduosSolicitud(): ResiduoRepositoryInterface&MockInterface
{
    $mapa = [
        1 => new Residuo(['nombre_tipo_residuo' => 'Ordinarios']),
        2 => new Residuo(['nombre_tipo_residuo' => 'Especiales']),
    ];

    $residuos = Mockery::mock(ResiduoRepositoryInterface::class);
    $residuos->shouldReceive('find')
        ->andReturnUsing(fn (int $id, array $relaciones = []) => $mapa[$id] ?? null)
        ->byDefault();

    return $residuos;
}

/** Repositorio de trámites simulado (sin respuestas por defecto). */
function mockTramitesSolicitud(): TramiteRepositoryInterface&MockInterface
{
    return Mockery::mock(TramiteRepositoryInterface::class);
}

/** Servicio real con repositorios simulados; si no se pasa alguno, se usa uno por defecto. */
function servicioSolicitudes(
    ?SolicitudRepositoryInterface $solicitudes = null,
    ?CiudadanoRepositoryInterface $ciudadanos = null,
    ?ResiduoRepositoryInterface $residuos = null,
    ?TramiteRepositoryInterface $tramites = null,
): SolicitudService {
    return new SolicitudService(
        $solicitudes ?? mockSolicitudes(),
        $ciudadanos ?? mockCiudadanosSolicitud(),
        $residuos ?? mockResiduosSolicitud(),
        $tramites ?? mockTramitesSolicitud(),
    );
}

/** Datos de una solicitud nueva de prueba: con espacios y la descripción (opcional) vacía. La UPZ es obligatoria. */
function datosSolicitud(array $cambios = []): array
{
    return array_merge([
        'id_ciudadano' => 1,
        'id_residuo' => 1,
        'direccion' => ' Calle 1 # 2-3 ',
        'upz' => ' Chapinero ',
        'descripcion' => '',
    ], $cambios);
}

/** Ejecuta la acción y devuelve los errores de validación (vacío si no hubo ninguno). */
function erroresSolicitud(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

/** Hace que create() devuelva una Solicitud con los mismos datos que recibió. */
function crearSolicitudDevuelveLoRecibido(SolicitudRepositoryInterface&MockInterface $solicitudes, Closure $verifica): void
{
    $solicitudes->shouldReceive('create')->once()
        ->withArgs($verifica)
        ->andReturnUsing(fn (array $d) => (new Solicitud)->forceFill($d));
}

// ---------------------------------------------------------------------------
// registrar
// ---------------------------------------------------------------------------

test('registra una solicitud que nace pendiente y con prioridad media', function () {
    $solicitudes = mockSolicitudes();
    crearSolicitudDevuelveLoRecibido($solicitudes, fn (array $d) => $d['estado_solicitud'] === 'pendiente'
        && $d['prioridad'] === 'media');

    expect(servicioSolicitudes($solicitudes)->registrar(datosSolicitud()))->toBeInstanceOf(Solicitud::class);
});

test('al registrar pone la fecha y la hora del reporte de este momento', function () {
    $solicitudes = mockSolicitudes();
    crearSolicitudDevuelveLoRecibido($solicitudes, fn (array $d) => $d['fecha_reporte'] === '2026-11-28'
        && $d['hora_reporte'] === '12:00:00');

    servicioSolicitudes($solicitudes)->registrar(datosSolicitud());
});

test('al registrar limpia los datos: sin espacios y vacío pasa a NULL', function () {
    $solicitudes = mockSolicitudes();
    crearSolicitudDevuelveLoRecibido($solicitudes, fn (array $d) => $d['direccion'] === 'Calle 1 # 2-3'
        && $d['upz'] === 'Chapinero'
        && $d['descripcion'] === null);

    servicioSolicitudes($solicitudes)->registrar(datosSolicitud());
});

test('al registrar ignora el estado y la fecha de cierre que se envíen', function () {
    $solicitudes = mockSolicitudes();
    crearSolicitudDevuelveLoRecibido($solicitudes, fn (array $d) => $d['estado_solicitud'] === 'pendiente'
        && ! array_key_exists('fecha_cierre', $d));

    servicioSolicitudes($solicitudes)->registrar(datosSolicitud([
        'estado_solicitud' => 'cerrada',
        'fecha_cierre' => '2026-01-01',
    ]));
});

test('al registrar acepta una prioridad en mayúsculas y la guarda en minúsculas', function () {
    $solicitudes = mockSolicitudes();
    crearSolicitudDevuelveLoRecibido($solicitudes, fn (array $d) => $d['prioridad'] === 'alta');

    servicioSolicitudes($solicitudes)->registrar(datosSolicitud(['prioridad' => ' ALTA ']));
});

test('al registrar rechaza una prioridad que no sea baja, media o alta', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('create');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->registrar(datosSolicitud(['prioridad' => 'urgente'])));

    expect($errores)->toBe(['prioridad' => ['La prioridad debe ser baja, media o alta.']]);
});

test('no registra si el ciudadano está inactivo', function () {
    $ciudadanos = mockCiudadanosSolicitud();
    $ciudadanos->shouldReceive('find')->with(1)->andReturn(ciudadanoSolicitud(1, estado: 0));

    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('create');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes, $ciudadanos)->registrar(datosSolicitud()));

    expect($errores)->toBe(['id_ciudadano' => ['El ciudadano no existe o está inactivo.']]);
});

test('no registra si el ciudadano no existe', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('create');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->registrar(datosSolicitud(['id_ciudadano' => 99])));

    expect($errores)->toBe(['id_ciudadano' => ['El ciudadano no existe o está inactivo.']]);
});

test('no registra si no se elige el tipo de residuo', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('create');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->registrar(datosSolicitud(['id_residuo' => ''])));

    expect($errores)->toBe(['id_residuo' => ['Debes elegir un tipo de residuo.']]);
});

test('no registra un tipo de residuo que no existe', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('create');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->registrar(datosSolicitud(['id_residuo' => 9])));

    expect($errores)->toBe(['id_residuo' => ['El tipo de residuo seleccionado no es válido.']]);
});

test('no registra un tipo de residuo que no sea Ordinarios ni Especiales', function () {
    $residuos = mockResiduosSolicitud();
    $residuos->shouldReceive('find')->with(3)->andReturn(new Residuo(['nombre_tipo_residuo' => 'Peligrosos']));

    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('create');

    $errores = erroresSolicitud(
        fn () => servicioSolicitudes($solicitudes, residuos: $residuos)->registrar(datosSolicitud(['id_residuo' => 3]))
    );

    expect($errores)->toBe(['id_residuo' => ['El tipo de residuo seleccionado no es válido.']]);
});

test('no registra una descripción de 251 caracteres', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('create');

    $errores = erroresSolicitud(
        fn () => servicioSolicitudes($solicitudes)->registrar(datosSolicitud(['descripcion' => str_repeat('a', 251)]))
    );

    expect($errores)->toBe(['descripcion' => ['La descripción no puede superar 250 caracteres.']]);
});

test('registra una descripción de exactamente 250 caracteres', function () {
    $solicitudes = mockSolicitudes();
    crearSolicitudDevuelveLoRecibido($solicitudes, fn (array $d) => mb_strlen($d['descripcion']) === 250);

    servicioSolicitudes($solicitudes)->registrar(datosSolicitud(['descripcion' => str_repeat('a', 250)]));
});

test('al registrar junta todos los errores en una sola excepción', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('create');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->registrar(datosSolicitud([
        'id_ciudadano' => 99,
        'id_residuo' => 9,
        'descripcion' => str_repeat('a', 251),
    ])));

    expect($errores)->toHaveKeys(['id_ciudadano', 'id_residuo', 'descripcion']);
});

// ---------------------------------------------------------------------------
// actualizar
// ---------------------------------------------------------------------------

test('actualiza una solicitud pendiente y solo cambia los campos editables', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 5
            && $d == ['direccion' => 'Carrera 7 # 8-9', 'upz' => 'Pardo Rubio'])   // estado e id_ciudadano se ignoran
        ->andReturn(new Solicitud);

    servicioSolicitudes($solicitudes)->actualizar(5, [
        'direccion' => ' Carrera 7 # 8-9 ',
        'upz' => ' Pardo Rubio ',
        'estado_solicitud' => 'cerrada',
        'id_ciudadano' => 3,
    ]);
});

test('al actualizar sin cambiar el residuo no lo vuelve a validar', function () {
    $residuos = mockResiduosSolicitud();
    $residuos->shouldNotReceive('find');

    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('update')->once()->andReturn(new Solicitud);

    servicioSolicitudes($solicitudes, residuos: $residuos)->actualizar(5, ['direccion' => 'Calle 9']);
});

test('al actualizar valida el nuevo tipo de residuo', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('update');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->actualizar(5, ['id_residuo' => 9]));

    expect($errores)->toBe(['id_residuo' => ['El tipo de residuo seleccionado no es válido.']]);
});

test('al actualizar rechaza una descripción de 251 caracteres', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('update');

    $errores = erroresSolicitud(
        fn () => servicioSolicitudes($solicitudes)->actualizar(5, ['descripcion' => str_repeat('a', 251)])
    );

    expect($errores)->toBe(['descripcion' => ['La descripción no puede superar 250 caracteres.']]);
});

test('solo se actualiza una solicitud pendiente', function (string $estado) {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('find')->with(5)->andReturn(solicitudPrueba(['estado_solicitud' => $estado]));
    $solicitudes->shouldNotReceive('update');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->actualizar(5, ['direccion' => 'Calle 9']));

    expect($errores)->toBe(['estado_solicitud' => ['Solo se puede modificar una solicitud pendiente.']]);
})->with(['en_proceso', 'atendida', 'cerrada', 'cancelada']);

test('al actualizar lanza 404 si la solicitud no existe', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('find')->with(99)->andReturnNull();

    servicioSolicitudes($solicitudes)->actualizar(99, ['direccion' => 'Calle 9']);
})->throws(ModelNotFoundException::class);

// ---------------------------------------------------------------------------
// cancelar
// ---------------------------------------------------------------------------

test('el dueño puede cancelar su solicitud pendiente', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('cambiarEstado')->with(5, 'cancelada')->once()
        ->andReturn(solicitudPrueba(['estado_solicitud' => 'cancelada']));

    $resultado = servicioSolicitudes($solicitudes)->cancelar(5, 1);

    expect($resultado->estado_solicitud)->toBe('cancelada');
});

test('un gestor puede cancelar la solicitud de otro ciudadano', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('cambiarEstado')->with(5, 'cancelada')->once()
        ->andReturn(solicitudPrueba(['estado_solicitud' => 'cancelada']));

    servicioSolicitudes($solicitudes)->cancelar(5, 2);
});

test('un tercero no puede cancelar la solicitud (403)', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('cambiarEstado');

    servicioSolicitudes($solicitudes)->cancelar(5, 3);
})->throws(AuthorizationException::class, 'No tienes permiso para cancelar esta solicitud.');

test('quien no existe no puede cancelar (403)', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('cambiarEstado');

    servicioSolicitudes($solicitudes)->cancelar(5, 99);
})->throws(AuthorizationException::class, 'No tienes permiso para cancelar esta solicitud.');

test('solo se cancela una solicitud pendiente', function (string $estado) {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('find')->with(5)->andReturn(solicitudPrueba(['estado_solicitud' => $estado]));
    $solicitudes->shouldNotReceive('cambiarEstado');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->cancelar(5, 1));

    expect($errores)->toBe(['estado_solicitud' => ['Solo se puede cancelar una solicitud pendiente.']]);
})->with(['en_proceso', 'atendida', 'cerrada', 'cancelada']);

test('al cancelar lanza 404 si la solicitud no existe', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('find')->with(99)->andReturnNull();

    servicioSolicitudes($solicitudes)->cancelar(99, 1);
})->throws(ModelNotFoundException::class);

// ---------------------------------------------------------------------------
// cerrar
// ---------------------------------------------------------------------------

test('un gestor cierra una solicitud atendida con el trámite finalizado', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('find')->with(5)->andReturn(solicitudPrueba(['estado_solicitud' => 'atendida']));
    $solicitudes->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 5
            && $d == ['estado_solicitud' => 'cerrada', 'fecha_cierre' => '2026-11-28'])
        ->andReturn(solicitudPrueba(['estado_solicitud' => 'cerrada']));

    $tramites = mockTramitesSolicitud();
    $tramites->shouldReceive('findPorSolicitudEnEstados')->with(5, ['finalizado'])->once()
        ->andReturn(new Tramite);

    $resultado = servicioSolicitudes($solicitudes, tramites: $tramites)->cerrar(5, 2);

    expect($resultado->estado_solicitud)->toBe('cerrada');
});

test('quien no es gestor no puede cerrar (403)', function (int $idActor) {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldNotReceive('find');
    $solicitudes->shouldNotReceive('update');

    servicioSolicitudes($solicitudes)->cerrar(5, $idActor);
})->with([
    'el ciudadano dueño' => 1,
    'un gestor inactivo' => 6,
    'un usuario que no existe' => 99,
])->throws(AuthorizationException::class, 'No tienes permiso para realizar esta acción.');

test('no se cierra una solicitud que no está atendida', function (string $estado) {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('find')->with(5)->andReturn(solicitudPrueba(['estado_solicitud' => $estado]));
    $solicitudes->shouldNotReceive('update');

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes)->cerrar(5, 2));

    expect($errores)->toBe(['estado_solicitud' => ['Solo se puede cerrar una solicitud atendida.']]);
})->with(['pendiente', 'en_proceso', 'cerrada', 'cancelada']);

test('no se cierra si el trámite no está finalizado', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('find')->with(5)->andReturn(solicitudPrueba(['estado_solicitud' => 'atendida']));
    $solicitudes->shouldNotReceive('update');

    $tramites = mockTramitesSolicitud();
    $tramites->shouldReceive('findPorSolicitudEnEstados')->with(5, ['finalizado'])->once()->andReturnNull();

    $errores = erroresSolicitud(fn () => servicioSolicitudes($solicitudes, tramites: $tramites)->cerrar(5, 2));

    expect($errores)->toBe(['estado_solicitud' => ['No se puede cerrar: el trámite aún no está finalizado.']]);
});

test('al cerrar lanza 404 si la solicitud no existe', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('find')->with(99)->andReturnNull();

    servicioSolicitudes($solicitudes)->cerrar(99, 2);
})->throws(ModelNotFoundException::class);

// ---------------------------------------------------------------------------
// prioridad por antigüedad
// ---------------------------------------------------------------------------

test('la prioridad depende de las horas que lleva la solicitud', function (int $horas, string $esperada) {
    $prioridad = servicioSolicitudes()->prioridadSegunAntiguedad(solicitudConAntiguedad($horas));

    expect($prioridad)->toBe($esperada);
})->with([
    '5 horas: baja' => [5, 'baja'],
    '12 horas: baja (el límite entra)' => [12, 'baja'],
    '13 horas: media' => [13, 'media'],
    '24 horas: media (el límite entra)' => [24, 'media'],
    '25 horas: alta' => [25, 'alta'],
    '36 horas: alta' => [36, 'alta'],
    '40 horas: alta' => [40, 'alta'],
]);

test('recalcularPrioridades cuenta solo las solicitudes que cambian', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('porEstado')->with('pendiente')->once()->andReturn(new Collection([
        solicitudConAntiguedad(5, 'baja', id: 1),    // ya es baja: no cambia
        solicitudConAntiguedad(30, 'media', id: 2),  // debe pasar a alta
        solicitudConAntiguedad(2, 'media', id: 3),   // debe pasar a baja
    ]));
    $solicitudes->shouldReceive('update')->with(2, ['prioridad' => 'alta'])->once()->andReturn(new Solicitud);
    $solicitudes->shouldReceive('update')->with(3, ['prioridad' => 'baja'])->once()->andReturn(new Solicitud);
    $solicitudes->shouldNotReceive('update')->with(1, Mockery::any());

    expect(servicioSolicitudes($solicitudes)->recalcularPrioridades())->toBe(2);
});

test('recalcularPrioridades devuelve 0 si ninguna cambia', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('porEstado')->with('pendiente')->once()->andReturn(new Collection([
        solicitudConAntiguedad(5, 'baja', id: 1),
        solicitudConAntiguedad(20, 'media', id: 2),
        solicitudConAntiguedad(40, 'alta', id: 3),
    ]));
    $solicitudes->shouldNotReceive('update');

    expect(servicioSolicitudes($solicitudes)->recalcularPrioridades())->toBe(0);
});

// ---------------------------------------------------------------------------
// consultas
// ---------------------------------------------------------------------------

test('obtener entrega la solicitud con su detalle', function () {
    $solicitud = solicitudPrueba();
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('findDetalle')->with(5)->once()->andReturn($solicitud);

    expect(servicioSolicitudes($solicitudes)->obtener(5))->toBe($solicitud);
});

test('obtener lanza 404 si la solicitud no existe', function () {
    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('findDetalle')->with(99)->andReturnNull();

    servicioSolicitudes($solicitudes)->obtener(99);
})->throws(ModelNotFoundException::class);

test('listarPorCiudadano y listarPorEstado delegan en el repositorio', function () {
    $delCiudadano = new Collection([solicitudPrueba()]);
    $delEstado = new Collection([solicitudPrueba(['id_solicitud' => 6])]);

    $solicitudes = mockSolicitudes();
    $solicitudes->shouldReceive('porCiudadano')->with(1)->once()->andReturn($delCiudadano);
    $solicitudes->shouldReceive('porEstado')->with('en_proceso')->once()->andReturn($delEstado);

    $servicio = servicioSolicitudes($solicitudes);

    expect($servicio->listarPorCiudadano(1))->toBe($delCiudadano)
        ->and($servicio->listarPorEstado('en_proceso'))->toBe($delEstado);
});
