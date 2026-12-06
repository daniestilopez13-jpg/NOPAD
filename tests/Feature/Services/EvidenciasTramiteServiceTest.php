<?php

/*
|--------------------------------------------------------------------------
| Pruebas del EvidenciasTramiteService
|--------------------------------------------------------------------------
|
| No usan MySQL: los repositorios se reemplazan por mocks y el disco
| 'public' es falso (Storage::fake), así que no se escribe ningún archivo
| real en storage/.
|
| Las fotos válidas se crean con UploadedFile::fake()->image(), que necesita
| la extensión GD de PHP. Si no la tienes, cambia ->image('foto.jpg') por
| ->create('foto.jpg', 100).
|
| El reloj se congela en 2026-11-28 12:00:00 (Carbon::setTestNow).
|
|   php artisan test --filter=EvidenciasTramiteService
|
*/

use App\Models\Ciudadano;
use App\Models\EvidenciasTramite;
use App\Models\Tramite;
use App\Repositories\Contracts\CiudadanoRepositoryInterface;
use App\Repositories\Contracts\EvidenciasTramiteRepositoryInterface;
use App\Repositories\Contracts\TramiteRepositoryInterface;
use App\Services\EvidenciasTramiteService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

// Arranca Laravel en cada prueba (config(), DB, modelos...).

beforeEach(function () {
    Carbon::setTestNow('2026-11-28 12:00:00');
    Storage::fake('public');

    config([
        'nopad.estado_activo' => 1,
        'nopad.rol_operativo_id' => 4,
        'nopad.evidencias_disco' => 'public',
        'nopad.evidencias_tramite_dir' => 'evidencias/tramite',
        'nopad.evidencia_extensiones' => ['jpg', 'png'],
        'nopad.evidencia_max_bytes' => 20 * 1024 * 1024,
        'nopad.evidencia_descripcion_max' => 250,
        'nopad.evidencia_tipo' => 'imagen',
    ]);
});

afterEach(function () {
    // Devuelve el reloj a la normalidad para no afectar otras pruebas.
    Carbon::setTestNow();
});

/** Un trámite de prueba: id 9, creado el 2026-11-25 a las 09:00. */
function tramiteEvidencia(): Tramite
{
    return (new Tramite)->forceFill([
        'id_tramite' => 9,
        'id_solicitud' => 5,
        'id_empresas' => 10,
        'estado_tramite' => 'en_ejecucion',
        'fecha_creacion' => '2026-11-25 09:00:00',
    ]);
}

/** Repositorio de evidencias simulado (sin respuestas por defecto: cada prueba define la suya). */
function mockEvidenciasTramite(): EvidenciasTramiteRepositoryInterface&MockInterface
{
    return Mockery::mock(EvidenciasTramiteRepositoryInterface::class);
}

/** Repositorio de trámites simulado. Por defecto: find(9) devuelve el trámite de prueba. */
function mockTramitesEvidencia(): TramiteRepositoryInterface&MockInterface
{
    $tramites = Mockery::mock(TramiteRepositoryInterface::class);
    $tramites->shouldReceive('find')->with(9)->andReturnUsing(fn () => tramiteEvidencia())->byDefault();

    return $tramites;
}

/**
 * Repositorio de ciudadanos simulado. Por defecto:
 *   1 = ciudadano, 2 = gestor, 4 = operativo (activos), 7 = operativo INACTIVO.
 * Cualquier otro id no existe.
 */
function mockCiudadanosEvidencia(): CiudadanoRepositoryInterface&MockInterface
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
        7 => $actor(7, 4, 0),
    ];

    $ciudadanos = Mockery::mock(CiudadanoRepositoryInterface::class);
    $ciudadanos->shouldReceive('find')
        ->andReturnUsing(fn (int $id, array $relaciones = []) => $mapa[$id] ?? null)
        ->byDefault();

    return $ciudadanos;
}

/** Servicio real con repositorios simulados; si no se pasa alguno, se usa uno por defecto. */
function servicioEvidenciasTramite(
    ?EvidenciasTramiteRepositoryInterface $evidencias = null,
    ?TramiteRepositoryInterface $tramites = null,
    ?CiudadanoRepositoryInterface $ciudadanos = null,
): EvidenciasTramiteService {
    return new EvidenciasTramiteService(
        $evidencias ?? mockEvidenciasTramite(),
        $tramites ?? mockTramitesEvidencia(),
        $ciudadanos ?? mockCiudadanosEvidencia(),
    );
}

/** Disco falso de las evidencias (Storage::fake), con su tipo real para que el editor vea assertExists(). */
function discoEvidenciasTramite(): FilesystemAdapter
{
    return Storage::disk('public');
}

/** Hace que create() devuelva una evidencia con los mismos datos que recibió. */
function crearEvidenciaTramiteDevuelveLoRecibido(EvidenciasTramiteRepositoryInterface&MockInterface $evidencias, Closure $verifica): void
{
    $evidencias->shouldReceive('create')->once()
        ->withArgs($verifica)
        ->andReturnUsing(fn (array $d) => (new EvidenciasTramite)->forceFill($d));
}

/** Ejecuta la acción y devuelve los errores de validación (vacío si no hubo ninguno). */
function erroresEvidenciaTramite(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

test('guarda una foto jpg válida y registra la evidencia del trámite', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => $d['id_tramite'] === 9
        && $d['tipo_archivo'] === 'imagen'
        && $d['fecha_evidencia'] === '2026-11-28'                         // hoy, si no se envía fecha
        && $d['descripcion'] === null
        && str_starts_with($d['ruta_archivo'], 'evidencias/tramite/')     // sin barra inicial
        && str_ends_with($d['ruta_archivo'], '.jpg'));

    $evidencia = servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'));

    expect($evidencia)->toBeInstanceOf(EvidenciasTramite::class);
    discoEvidenciasTramite()->assertExists($evidencia->ruta_archivo);
});

test('guarda una foto png válida', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => str_ends_with($d['ruta_archivo'], '.png'));

    $evidencia = servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.png'));

    discoEvidenciasTramite()->assertExists($evidencia->ruta_archivo);
});

test('una foto .jpeg se acepta y se guarda como jpg', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => str_ends_with($d['ruta_archivo'], '.jpg'));

    $evidencia = servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpeg'));

    discoEvidenciasTramite()->assertExists($evidencia->ruta_archivo);
});

test('rechaza los archivos que no son jpg ni png', function (string $nombre) {
    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldNotReceive('create');

    $errores = erroresEvidenciaTramite(
        fn () => servicioEvidenciasTramite($evidencias)->agregar(9, 4, UploadedFile::fake()->create($nombre, 100))
    );

    expect($errores)->toBe(['archivo' => ['El archivo debe ser una foto (jpg, png).']]);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with(['foto.gif', 'documento.pdf']);

test('acepta una foto de exactamente 20 MB', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => true);

    $foto = UploadedFile::fake()->image('foto.jpg')->size(20480);   // 20480 KB = 20 MB

    $evidencia = servicioEvidenciasTramite($evidencias)->agregar(9, 4, $foto);

    expect($evidencia)->toBeInstanceOf(EvidenciasTramite::class);
});

test('rechaza una foto de 20481 KB (un poco más de 20 MB)', function () {
    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldNotReceive('create');

    $foto = UploadedFile::fake()->image('foto.jpg')->size(20481);

    $errores = erroresEvidenciaTramite(fn () => servicioEvidenciasTramite($evidencias)->agregar(9, 4, $foto));

    expect($errores)->toBe(['archivo' => ['La foto no puede pesar más de 20 MB.']]);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('solo un operativo activo puede subir evidencias (403)', function (int $idActor) {
    $tramites = mockTramitesEvidencia();
    $tramites->shouldNotReceive('find');

    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldNotReceive('create');

    expect(fn () => servicioEvidenciasTramite($evidencias, $tramites)
        ->agregar(9, $idActor, UploadedFile::fake()->image('foto.jpg')))
        ->toThrow(AuthorizationException::class, 'No tienes permiso para realizar esta acción.');

    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with([
    'un ciudadano' => 1,
    'un gestor' => 2,
    'un operativo inactivo' => 7,
    'un usuario que no existe' => 99,
]);

test('al agregar lanza 404 si el trámite no existe', function () {
    $tramites = mockTramitesEvidencia();
    $tramites->shouldReceive('find')->with(99)->andReturnNull();

    servicioEvidenciasTramite(tramites: $tramites)
        ->agregar(99, 4, UploadedFile::fake()->image('foto.jpg'));
})->throws(ModelNotFoundException::class);

test('no sube fotos a un trámite finalizado o cancelado', function (string $estado) {
    $tramites = mockTramitesEvidencia();
    $tramites->shouldReceive('find')->with(9)
        ->andReturnUsing(fn () => tramiteEvidencia()->forceFill(['estado_tramite' => $estado]));

    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldNotReceive('create');

    $errores = erroresEvidenciaTramite(fn () => servicioEvidenciasTramite($evidencias, $tramites)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg')));

    expect($errores)->toBe([
        'estado_tramite' => ['Solo se pueden subir fotos a un trámite asignado o en ejecución.'],
    ]);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with(['finalizado', 'cancelado']);

test('sube fotos a un trámite asignado', function () {
    $tramites = mockTramitesEvidencia();
    $tramites->shouldReceive('find')->with(9)
        ->andReturnUsing(fn () => tramiteEvidencia()->forceFill(['estado_tramite' => 'asignado']));

    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => $d['id_tramite'] === 9);

    $evidencia = servicioEvidenciasTramite($evidencias, $tramites)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'));

    discoEvidenciasTramite()->assertExists($evidencia->ruta_archivo);
});

test('guarda la descripción sin espacios', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => $d['descripcion'] === 'Basura recogida');

    servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'), descripcion: '  Basura recogida  ');
});

test('una descripción vacía se guarda como NULL', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => $d['descripcion'] === null);

    servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'), descripcion: '   ');
});

test('rechaza una descripción de 251 caracteres', function () {
    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldNotReceive('create');

    $errores = erroresEvidenciaTramite(fn () => servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'), descripcion: str_repeat('a', 251)));

    expect($errores)->toBe(['descripcion' => ['La descripción no puede superar 250 caracteres.']]);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('acepta una descripción de exactamente 250 caracteres', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => mb_strlen($d['descripcion']) === 250);

    servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'), descripcion: str_repeat('a', 250));
});

test('rechaza una fecha anterior a la creación del trámite', function () {
    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldNotReceive('create');

    $errores = erroresEvidenciaTramite(fn () => servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'), fecha: '2026-11-24'));

    expect($errores)->toBe([
        'fecha_evidencia' => ['La fecha de la evidencia no puede ser anterior a la fecha de creación del trámite.'],
    ]);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('acepta una fecha igual a la de creación del trámite', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => $d['fecha_evidencia'] === '2026-11-25');

    servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'), fecha: '2026-11-25');
});

test('una fecha vacía se trata como hoy', function () {
    $evidencias = mockEvidenciasTramite();
    crearEvidenciaTramiteDevuelveLoRecibido($evidencias, fn (array $d) => $d['fecha_evidencia'] === '2026-11-28');

    servicioEvidenciasTramite($evidencias)
        ->agregar(9, 4, UploadedFile::fake()->image('foto.jpg'), fecha: '   ');
});

test('junta todos los errores en una sola excepción', function () {
    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldNotReceive('create');

    $errores = erroresEvidenciaTramite(fn () => servicioEvidenciasTramite($evidencias)->agregar(
        9,
        4,
        UploadedFile::fake()->create('foto.gif', 100),
        descripcion: str_repeat('a', 251),
        fecha: '2026-11-24',
    ));

    expect($errores)->toHaveKeys(['archivo', 'descripcion', 'fecha_evidencia']);
});

test('si el repositorio falla al guardar, borra el archivo y relanza el error', function () {
    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldReceive('create')->once()->andThrow(new RuntimeException('Falla la base de datos'));

    expect(fn () => servicioEvidenciasTramite($evidencias)->agregar(9, 4, UploadedFile::fake()->image('foto.jpg')))
        ->toThrow(RuntimeException::class, 'Falla la base de datos');

    // El archivo ya se había guardado en el disco; no debe quedar huérfano.
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('listarPorTramite entrega las evidencias del repositorio', function () {
    $lista = new Collection([new EvidenciasTramite]);
    $evidencias = mockEvidenciasTramite();
    $evidencias->shouldReceive('porTramite')->with(9)->once()->andReturn($lista);

    expect(servicioEvidenciasTramite($evidencias)->listarPorTramite(9))->toBe($lista);
});
