<?php

/*
|--------------------------------------------------------------------------
| Pruebas del TramiteService
|--------------------------------------------------------------------------
|
| No usan MySQL: los repositorios se reemplazan por mocks.
|
| asignar() y cambiarEstado() usan DB::transaction. Con mocks no se toca
| ninguna tabla, así que funcionan sobre el SQLite en memoria de phpunit.xml.
|
| El reloj se congela en 2026-11-28 12:00:00 (Carbon::setTestNow) para que
| fecha_creacion y fecha_limite sean predecibles.
|
|   php artisan test --filter=TramiteService
|
*/

use App\Models\Ciudadano;
use App\Models\EmpresaRecolectora;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Models\Tramite;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\EmpresaRecolectoraRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use App\Services\TramiteService;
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
        'nopad.rol_gestor_id' => 2,
        'nopad.rol_operativo_id' => 4,
        'nopad.tramite_plazo_horas' => 36,
        'nopad.residuo.ordinarios' => 'Ordinarios',
        'nopad.residuo.especiales' => 'Especiales',
        'nopad.empresa_defecto.ordinarios' => 'PromoAmbiental',
        'nopad.empresa_defecto.especiales' => 'AguasdeBogota',
    ]);
});

afterEach(function () {
    // Devuelve el reloj a la normalidad para no afectar otras pruebas.
    Carbon::setTestNow();
});

/** Una solicitud de prueba con su tipo de residuo cargado (1 = Ordinarios, 2 = Especiales). */
function solicitudTramite(string $estado = 'pendiente', int $residuo = 1): Solicitud
{
    return (new Solicitud)
        ->forceFill([
            'id_solicitud' => 5,
            'id_ciudadano' => 1,
            'id_residuo' => $residuo,
            'estado_solicitud' => $estado,
        ])
        ->setRelation('residuo', new Residuo([
            'nombre_tipo_residuo' => $residuo === 1 ? 'Ordinarios' : 'Especiales',
        ]));
}

/** Una empresa de prueba: $tipo es el id del tipo de residuo que recolecta. */
function empresaTramite(int $id, int $tipo, string $nombre = 'Empresa'): EmpresaRecolectora
{
    return (new EmpresaRecolectora)->forceFill([
        'id_empresas' => $id,
        'id_tipo_residuo' => $tipo,
        'nombre' => $nombre,
    ]);
}

/** Un trámite de prueba (id 9, de la solicitud 5), creado hoy a las 08:00. */
function tramitePrueba(string $estado = 'asignado', int $empresa = 10): Tramite
{
    return (new Tramite)->forceFill([
        'id_tramite' => 9,
        'id_solicitud' => 5,
        'id_empresas' => $empresa,
        'estado_tramite' => $estado,
        'fecha_creacion' => '2026-11-28 08:00:00',
        'fecha_limite' => '2026-11-29 20:00:00',
    ]);
}

/** Repositorio de trámites simulado. Por defecto: la solicitud no tiene ningún trámite vigente. */
function mockTramites(): TramiteRepositoryInterface&MockInterface
{
    $tramites = Mockery::mock(TramiteRepositoryInterface::class);
    $tramites->shouldReceive('findPorSolicitudEnEstados')->andReturnNull()->byDefault();

    return $tramites;
}

/** Repositorio de solicitudes simulado. Por defecto: la solicitud 5 es de Ordinarios y está pendiente. */
function mockSolicitudesTramite(): SolicitudRepositoryInterface&MockInterface
{
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('findDetalle')->with(5)->andReturnUsing(fn () => solicitudTramite())->byDefault();
    $solicitudes->shouldReceive('find')->with(5)->andReturnUsing(fn () => solicitudTramite())->byDefault();
    $solicitudes->shouldReceive('cambiarEstado')->andReturn(new Solicitud)->byDefault();

    return $solicitudes;
}

/**
 * Repositorio de empresas simulado. Por defecto:
 *   10 = PromoAmbiental (Ordinarios), 11 = AguasdeBogota (Especiales),
 *   12 = EcoRecolectores (Ordinarios). Cualquier otro id no existe.
 */
function mockEmpresasTramite(): EmpresaRecolectoraRepositoryInterface&MockInterface
{
    $promo = empresaTramite(10, 1, 'PromoAmbiental');
    $aguas = empresaTramite(11, 2, 'AguasdeBogota');
    $eco = empresaTramite(12, 1, 'EcoRecolectores');

    $porId = [10 => $promo, 11 => $aguas, 12 => $eco];
    $porNombre = ['PromoAmbiental' => $promo, 'AguasdeBogota' => $aguas, 'EcoRecolectores' => $eco];

    $empresas = Mockery::mock(EmpresaRecolectoraRepositoryInterface::class);
    $empresas->shouldReceive('find')
        ->andReturnUsing(fn (int $id, array $relaciones = []) => $porId[$id] ?? null)
        ->byDefault();
    $empresas->shouldReceive('findByNombre')
        ->andReturnUsing(fn (string $nombre) => $porNombre[$nombre] ?? null)
        ->byDefault();

    return $empresas;
}

/**
 * Repositorio de ciudadanos simulado. Por defecto:
 *   1 = ciudadano, 2 = gestor, 4 = operativo (los tres activos),
 *   6 = gestor INACTIVO, 7 = operativo INACTIVO. Cualquier otro id no existe.
 */
function mockCiudadanosTramite(): CiudadanoRepositoryInterface&MockInterface
{
    $actor = fn (int $id, int $rol, int $estado = 1) => (new Ciudadano)->forceFill([
        'id_ciudadano' => $id,
        'id_rol' => $rol,
        'estado_ciudadano' => $estado,
    ]);

    $mapa = [
        1 => $actor(1, 1),
        2 => $actor(2, 2),
        4 => $actor(4, 4),
        6 => $actor(6, 2, 0),
        7 => $actor(7, 4, 0),
    ];

    $ciudadanos = Mockery::mock(CiudadanoRepositoryInterface::class);
    $ciudadanos->shouldReceive('find')
        ->andReturnUsing(fn (int $id, array $relaciones = []) => $mapa[$id] ?? null)
        ->byDefault();

    return $ciudadanos;
}

/** Servicio real con repositorios simulados; si no se pasa alguno, se usa uno por defecto. */
function servicioTramites(
    ?TramiteRepositoryInterface $tramites = null,
    ?SolicitudRepositoryInterface $solicitudes = null,
    ?EmpresaRecolectoraRepositoryInterface $empresas = null,
    ?CiudadanoRepositoryInterface $ciudadanos = null,
): TramiteService {
    return new TramiteService(
        $tramites ?? mockTramites(),
        $solicitudes ?? mockSolicitudesTramite(),
        $empresas ?? mockEmpresasTramite(),
        $ciudadanos ?? mockCiudadanosTramite(),
    );
}

/** Ejecuta la acción y devuelve los errores de validación (vacío si no hubo ninguno). */
function erroresTramite(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

/** Hace que create() devuelva un Tramite con los mismos datos que recibió. */
function crearTramiteDevuelveLoRecibido(TramiteRepositoryInterface&MockInterface $tramites, Closure $verifica): void
{
    $tramites->shouldReceive('create')->once()
        ->withArgs($verifica)
        ->andReturnUsing(fn (array $d) => (new Tramite)->forceFill($d));
}

// ---------------------------------------------------------------------------
// asignar
// ---------------------------------------------------------------------------

test('asigna una solicitud pendiente a una empresa y la deja en proceso', function () {
    $tramites = mockTramites();
    crearTramiteDevuelveLoRecibido($tramites, fn (array $d) => $d['id_solicitud'] === 5
        && $d['id_empresas'] === 10
        && $d['observaciones'] === 'Llevar bolsas'                // sin espacios
        && $d['estado_tramite'] === 'asignado');

    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldReceive('cambiarEstado')->with(5, 'en_proceso')->once()->andReturn(new Solicitud);

    $empresas = mockEmpresasTramite();
    $empresas->shouldNotReceive('findByNombre');   // se eligió empresa: no se usa la de por defecto

    $tramite = servicioTramites($tramites, $solicitudes, $empresas)
        ->asignar(5, 2, 10, ['observaciones' => ' Llevar bolsas ']);

    expect($tramite)->toBeInstanceOf(Tramite::class);
});

test('al asignar, las observaciones vacías se guardan como NULL', function () {
    $tramites = mockTramites();
    crearTramiteDevuelveLoRecibido($tramites, fn (array $d) => $d['observaciones'] === null);

    servicioTramites($tramites)->asignar(5, 2, 10, ['observaciones' => '   ']);
});

test('solo un gestor activo puede asignar (403)', function (int $idActor) {
    $tramites = mockTramites();
    $tramites->shouldNotReceive('create');

    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldNotReceive('findDetalle');
    $solicitudes->shouldNotReceive('cambiarEstado');

    servicioTramites($tramites, $solicitudes)->asignar(5, $idActor, 10);
})->with([
    'un ciudadano' => 1,
    'un operativo' => 4,
    'un gestor inactivo' => 6,
    'un usuario que no existe' => 99,
])->throws(AuthorizationException::class, 'No tienes permiso para realizar esta acción.');

test('al asignar lanza 404 si la solicitud no existe', function () {
    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldReceive('findDetalle')->with(99)->andReturnNull();

    servicioTramites(solicitudes: $solicitudes)->asignar(99, 2, 10);
})->throws(ModelNotFoundException::class);

test('no asigna una solicitud que no está pendiente', function (string $estado) {
    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldReceive('findDetalle')->with(5)->andReturn(solicitudTramite($estado));
    $solicitudes->shouldNotReceive('cambiarEstado');

    $tramites = mockTramites();
    $tramites->shouldNotReceive('create');

    $errores = erroresTramite(fn () => servicioTramites($tramites, $solicitudes)->asignar(5, 2, 10));

    expect($errores)->toBe(['id_solicitud' => ['Solo se puede asignar una solicitud pendiente.']]);
})->with(['en_proceso', 'atendida', 'cerrada', 'cancelada']);

test('no asigna una solicitud que ya tiene un trámite vigente', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('findPorSolicitudEnEstados')
        ->with(5, ['asignado', 'en_ejecucion'])->once()
        ->andReturn(tramitePrueba());
    $tramites->shouldNotReceive('create');

    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldNotReceive('cambiarEstado');

    $errores = erroresTramite(fn () => servicioTramites($tramites, $solicitudes)->asignar(5, 2, 10));

    expect($errores)->toBe(['id_solicitud' => ['La solicitud ya tiene un trámite vigente.']]);
});

test('no asigna una empresa que recolecta otro tipo de residuo', function () {
    $tramites = mockTramites();
    $tramites->shouldNotReceive('create');

    // La solicitud es de Ordinarios; la empresa 11 (AguasdeBogota) recolecta Especiales.
    $errores = erroresTramite(fn () => servicioTramites($tramites)->asignar(5, 2, 11));

    expect($errores)->toBe(['id_empresas' => ['La empresa no recolecta este tipo de residuo.']]);
});

test('no asigna una empresa que no existe', function () {
    $tramites = mockTramites();
    $tramites->shouldNotReceive('create');

    $errores = erroresTramite(fn () => servicioTramites($tramites)->asignar(5, 2, 99));

    expect($errores)->toBe(['id_empresas' => ['No hay una empresa disponible para este tipo de residuo.']]);
});

test('si no se elige empresa y es Ordinarios, usa PromoAmbiental', function () {
    $empresas = mockEmpresasTramite();
    $empresas->shouldReceive('findByNombre')->with('PromoAmbiental')->once()
        ->andReturn(empresaTramite(10, 1, 'PromoAmbiental'));

    $tramites = mockTramites();
    crearTramiteDevuelveLoRecibido($tramites, fn (array $d) => $d['id_empresas'] === 10);

    servicioTramites($tramites, empresas: $empresas)->asignar(5, 2);
});

test('si no se elige empresa y es Especiales, usa AguasdeBogota', function () {
    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldReceive('findDetalle')->with(5)->andReturn(solicitudTramite(residuo: 2));

    $empresas = mockEmpresasTramite();
    $empresas->shouldReceive('findByNombre')->with('AguasdeBogota')->once()
        ->andReturn(empresaTramite(11, 2, 'AguasdeBogota'));

    $tramites = mockTramites();
    crearTramiteDevuelveLoRecibido($tramites, fn (array $d) => $d['id_empresas'] === 11);

    servicioTramites($tramites, $solicitudes, $empresas)->asignar(5, 2);
});

test('si no existe la empresa por defecto, no asigna', function () {
    $empresas = mockEmpresasTramite();
    $empresas->shouldReceive('findByNombre')->with('PromoAmbiental')->andReturnNull();

    $tramites = mockTramites();
    $tramites->shouldNotReceive('create');

    $errores = erroresTramite(fn () => servicioTramites($tramites, empresas: $empresas)->asignar(5, 2));

    expect($errores)->toBe(['id_empresas' => ['No hay una empresa disponible para este tipo de residuo.']]);
});

test('la fecha de creación es de este momento y el plazo por defecto es de 36 horas', function () {
    $tramites = mockTramites();
    crearTramiteDevuelveLoRecibido($tramites, fn (array $d) => $d['fecha_creacion']->equalTo(Carbon::now())
        && $d['fecha_limite']->equalTo(Carbon::now()->addHours(36)));

    servicioTramites($tramites)->asignar(5, 2, 10);
});

test('acepta un plazo propio dentro de las 36 horas', function () {
    $limite = Carbon::now()->addHours(10);

    $tramites = mockTramites();
    crearTramiteDevuelveLoRecibido($tramites, fn (array $d) => $d['fecha_limite']->equalTo($limite));

    servicioTramites($tramites)->asignar(5, 2, 10, ['fecha_limite' => $limite->toDateTimeString()]);
});

test('acepta un plazo de exactamente 36 horas', function () {
    $limite = Carbon::now()->addHours(36);

    $tramites = mockTramites();
    crearTramiteDevuelveLoRecibido($tramites, fn (array $d) => $d['fecha_limite']->equalTo($limite));

    servicioTramites($tramites)->asignar(5, 2, 10, ['fecha_limite' => $limite->toDateTimeString()]);
});

test('el plazo vacío se trata como si no se hubiera enviado', function () {
    $tramites = mockTramites();
    crearTramiteDevuelveLoRecibido($tramites, fn (array $d) => $d['fecha_limite']->equalTo(Carbon::now()->addHours(36)));

    servicioTramites($tramites)->asignar(5, 2, 10, ['fecha_limite' => '']);
});

test('no acepta un plazo anterior a la creación', function () {
    $tramites = mockTramites();
    $tramites->shouldNotReceive('create');

    $anterior = Carbon::now()->subSecond()->toDateTimeString();

    $errores = erroresTramite(
        fn () => servicioTramites($tramites)->asignar(5, 2, 10, ['fecha_limite' => $anterior])
    );

    expect($errores)->toBe(['fecha_limite' => ['La fecha límite no puede ser anterior a la fecha de creación.']]);
});

test('no acepta un plazo de más de 36 horas', function () {
    $tramites = mockTramites();
    $tramites->shouldNotReceive('create');

    $demasiado = Carbon::now()->addHours(36)->addSecond()->toDateTimeString();

    $errores = erroresTramite(
        fn () => servicioTramites($tramites)->asignar(5, 2, 10, ['fecha_limite' => $demasiado])
    );

    expect($errores)->toBe(['fecha_limite' => ['La fecha límite no puede superar 36 horas desde la creación.']]);
});

test('al asignar junta todos los errores en una sola excepción', function () {
    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldReceive('findDetalle')->with(5)->andReturn(solicitudTramite('en_proceso'));

    $tramites = mockTramites();
    $tramites->shouldNotReceive('create');

    $errores = erroresTramite(fn () => servicioTramites($tramites, $solicitudes)->asignar(5, 2, 11, [
        'fecha_limite' => Carbon::now()->addDays(5)->toDateTimeString(),
    ]));

    expect($errores)->toHaveKeys(['id_solicitud', 'id_empresas', 'fecha_limite']);
});

// ---------------------------------------------------------------------------
// cambiarEstado
// ---------------------------------------------------------------------------

test('cambia el estado del trámite y mueve el de la solicitud', function (string $desde, string $hasta, ?string $efecto) {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba($desde));
    $tramites->shouldReceive('cambiarEstado')->with(9, $hasta)->once()->andReturn(tramitePrueba($hasta));

    $solicitudes = mockSolicitudesTramite();

    if ($efecto === null) {
        $solicitudes->shouldNotReceive('cambiarEstado');            // en_ejecucion no toca la solicitud
    } else {
        $solicitudes->shouldReceive('cambiarEstado')->with(5, $efecto)->once()->andReturn(new Solicitud);
    }

    $resultado = servicioTramites($tramites, $solicitudes)->cambiarEstado(9, 4, $hasta);

    expect($resultado->estado_tramite)->toBe($hasta);
})->with([
    'asignado a en_ejecucion (la solicitud no cambia)' => ['asignado', 'en_ejecucion', null],
    'asignado a cancelado (la solicitud vuelve a pendiente)' => ['asignado', 'cancelado', 'pendiente'],
    'en_ejecucion a finalizado (la solicitud queda atendida)' => ['en_ejecucion', 'finalizado', 'atendida'],
    'en_ejecucion a cancelado (la solicitud vuelve a pendiente)' => ['en_ejecucion', 'cancelado', 'pendiente'],
]);

test('no permite los pasos de estado que no están en la lista', function (string $desde, string $hasta, string $mensaje) {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba($desde));
    $tramites->shouldNotReceive('cambiarEstado');

    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldNotReceive('cambiarEstado');

    $errores = erroresTramite(fn () => servicioTramites($tramites, $solicitudes)->cambiarEstado(9, 4, $hasta));

    expect($errores)->toBe(['estado_tramite' => [$mensaje]]);
})->with([
    'asignado a finalizado (se salta en_ejecucion)' => ['asignado', 'finalizado', 'No se puede pasar el trámite de "asignado" a "finalizado".'],
    'en_ejecucion a asignado (no se retrocede)' => ['en_ejecucion', 'asignado', 'No se puede pasar el trámite de "en ejecución" a "asignado".'],
    'finalizado a en_ejecucion' => ['finalizado', 'en_ejecucion', 'No se puede pasar el trámite de "finalizado" a "en ejecución".'],
    'finalizado a cancelado' => ['finalizado', 'cancelado', 'No se puede pasar el trámite de "finalizado" a "cancelado".'],
    'cancelado a asignado' => ['cancelado', 'asignado', 'No se puede pasar el trámite de "cancelado" a "asignado".'],
    'asignado a un estado inventado' => ['asignado', 'volando', 'No se puede pasar el trámite de "asignado" a "volando".'],
]);

test('solo un operativo activo puede cambiar el estado (403)', function (int $idActor) {
    $tramites = mockTramites();
    $tramites->shouldNotReceive('find');
    $tramites->shouldNotReceive('cambiarEstado');

    servicioTramites($tramites)->cambiarEstado(9, $idActor, 'en_ejecucion');
})->with([
    'un ciudadano' => 1,
    'un gestor' => 2,
    'un operativo inactivo' => 7,
    'un usuario que no existe' => 99,
])->throws(AuthorizationException::class, 'No tienes permiso para realizar esta acción.');

test('al cambiar el estado lanza 404 si el trámite no existe', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(99)->andReturnNull();

    servicioTramites($tramites)->cambiarEstado(99, 4, 'en_ejecucion');
})->throws(ModelNotFoundException::class);

// ---------------------------------------------------------------------------
// reasignar
// ---------------------------------------------------------------------------

test('reasigna un trámite vigente a otra empresa y vuelve a asignado', function (string $estado) {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba($estado));
    $tramites->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $id === 9
            && $d == ['id_empresas' => 12, 'estado_tramite' => 'asignado'])
        ->andReturn(tramitePrueba('asignado', 12));

    $resultado = servicioTramites($tramites)->reasignar(9, 2, 12);

    expect($resultado->id_empresas)->toBe(12)
        ->and($resultado->estado_tramite)->toBe('asignado');
})->with(['asignado', 'en_ejecucion']);

test('al reasignar el trámite hereda el plazo que le quedaba', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba('en_ejecucion'));
    $tramites->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => ! array_key_exists('fecha_limite', $d)
            && ! array_key_exists('fecha_creacion', $d))
        ->andReturn(tramitePrueba('asignado', 12));

    servicioTramites($tramites)->reasignar(9, 2, 12);
});

test('al reasignar guarda las observaciones si se envían', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba());
    $tramites->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => $d == [
            'id_empresas' => 12,
            'estado_tramite' => 'asignado',
            'observaciones' => 'Falla del camión',
        ])
        ->andReturn(tramitePrueba('asignado', 12));

    servicioTramites($tramites)->reasignar(9, 2, 12, ' Falla del camión ');
});

test('al reasignar, unas observaciones vacías no borran las que había', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba());
    $tramites->shouldReceive('update')->once()
        ->withArgs(fn (int $id, array $d) => ! array_key_exists('observaciones', $d))
        ->andReturn(tramitePrueba('asignado', 12));

    servicioTramites($tramites)->reasignar(9, 2, 12, '   ');
});

test('no reasigna a la misma empresa', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba('asignado', 10));
    $tramites->shouldNotReceive('update');

    $errores = erroresTramite(fn () => servicioTramites($tramites)->reasignar(9, 2, 10));

    expect($errores)->toBe(['id_empresas' => ['La empresa nueva debe ser distinta de la actual.']]);
});

test('no reasigna a una empresa de otro tipo de residuo', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba());
    $tramites->shouldNotReceive('update');

    // La solicitud es de Ordinarios; la empresa 11 recolecta Especiales.
    $errores = erroresTramite(fn () => servicioTramites($tramites)->reasignar(9, 2, 11));

    expect($errores)->toBe(['id_empresas' => ['La empresa no recolecta este tipo de residuo.']]);
});

test('no reasigna a una empresa que no existe', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba());
    $tramites->shouldNotReceive('update');

    $errores = erroresTramite(fn () => servicioTramites($tramites)->reasignar(9, 2, 99));

    expect($errores)->toBe(['id_empresas' => ['La empresa seleccionada no existe.']]);
});

test('no reasigna un trámite finalizado o cancelado', function (string $estado) {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9)->andReturn(tramitePrueba($estado));
    $tramites->shouldNotReceive('update');

    $errores = erroresTramite(fn () => servicioTramites($tramites)->reasignar(9, 2, 12));

    expect($errores)->toBe(['estado_tramite' => ['Solo se puede reasignar un trámite asignado o en ejecución.']]);
})->with(['finalizado', 'cancelado']);

test('solo un gestor activo puede reasignar (403)', function (int $idActor) {
    $tramites = mockTramites();
    $tramites->shouldNotReceive('find');
    $tramites->shouldNotReceive('update');

    servicioTramites($tramites)->reasignar(9, $idActor, 12);
})->with([
    'un ciudadano' => 1,
    'un operativo' => 4,
    'un gestor inactivo' => 6,
    'un usuario que no existe' => 99,
])->throws(AuthorizationException::class, 'No tienes permiso para realizar esta acción.');

test('al reasignar lanza 404 si el trámite no existe', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(99)->andReturnNull();

    servicioTramites($tramites)->reasignar(99, 2, 12);
})->throws(ModelNotFoundException::class);

// ---------------------------------------------------------------------------
// consultas
// ---------------------------------------------------------------------------

test('obtener carga la solicitud, la empresa y las evidencias del trámite', function () {
    $tramite = tramitePrueba();
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->with(9, ['solicitud', 'empresa', 'evidencias'])->once()->andReturn($tramite);

    expect(servicioTramites($tramites)->obtener(9))->toBe($tramite);
});

test('obtener lanza 404 si el trámite no existe', function () {
    $tramites = mockTramites();
    $tramites->shouldReceive('find')->andReturnNull();

    servicioTramites($tramites)->obtener(99);
})->throws(ModelNotFoundException::class);

test('listarPorSolicitud y listarPorEmpresa delegan en el repositorio', function () {
    $deLaSolicitud = new Collection([tramitePrueba()]);
    $deLaEmpresa = new Collection([tramitePrueba('en_ejecucion')]);

    $tramites = mockTramites();
    $tramites->shouldReceive('porSolicitud')->with(5)->once()->andReturn($deLaSolicitud);
    $tramites->shouldReceive('porEmpresa')->with(10)->once()->andReturn($deLaEmpresa);

    $servicio = servicioTramites($tramites);

    expect($servicio->listarPorSolicitud(5))->toBe($deLaSolicitud)
        ->and($servicio->listarPorEmpresa(10))->toBe($deLaEmpresa);
});

test('empresasDisponibles entrega las empresas del tipo de residuo de la solicitud', function () {
    $lista = new Collection([empresaTramite(10, 1)]);

    $empresas = mockEmpresasTramite();
    $empresas->shouldReceive('porTipoResiduo')->with(1)->once()->andReturn($lista);

    expect(servicioTramites(empresas: $empresas)->empresasDisponibles(5))->toBe($lista);
});

test('empresasDisponibles lanza 404 si la solicitud no existe', function () {
    $solicitudes = mockSolicitudesTramite();
    $solicitudes->shouldReceive('find')->with(99)->andReturnNull();

    servicioTramites(solicitudes: $solicitudes)->empresasDisponibles(99);
})->throws(ModelNotFoundException::class);

test('listarVigentes pide al repositorio los trámites asignados o en ejecución de solicitudes en proceso', function () {
    $lista = new Collection([tramitePrueba('asignado'), tramitePrueba('en_ejecucion')]);

    $tramites = mockTramites();
    $tramites->shouldReceive('enCurso')->with(['asignado', 'en_ejecucion'], 'en_proceso')->once()->andReturn($lista);

    expect(servicioTramites($tramites)->listarVigentes())->toBe($lista);
});
