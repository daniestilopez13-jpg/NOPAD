<?php

/*
|--------------------------------------------------------------------------
| Pruebas del EvidenciasCiudadanoService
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
|   php artisan test --filter=EvidenciasCiudadanoService
|
*/

use App\Models\EvidenciasCiudadano;
use App\Models\Solicitud;
use App\Repositories\Contracts\EvidenciasCiudadanoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Services\EvidenciasCiudadanoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
        'nopad.evidencias_disco' => 'public',
        'nopad.evidencias_ciudadano_dir' => 'evidencias/ciudadano',
        'nopad.evidencia_extensiones' => ['jpg', 'png'],
        'nopad.evidencia_max_bytes' => 20 * 1024 * 1024,
        'nopad.evidencias_ciudadano_max_fotos' => 3,
        'nopad.evidencias_ciudadano_max_bytes_total' => 20 * 1024 * 1024,
        'nopad.evidencia_tipo' => 'imagen',
    ]);
});

afterEach(function () {
    // Devuelve el reloj a la normalidad para no afectar otras pruebas.
    Carbon::setTestNow();
});

/** Una solicitud de prueba: id 5, del ciudadano 1, reportada el 2026-11-20. */
function solicitudEvidencia(): Solicitud
{
    return (new Solicitud)->forceFill([
        'id_solicitud' => 5,
        'id_ciudadano' => 1,
        'fecha_reporte' => '2026-11-20',
    ]);
}

/**
 * Repositorio de evidencias simulado. Por defecto la solicitud no tiene fotos
 * guardadas (porSolicitud vacío); create() lo define cada prueba.
 */
function mockEvidenciasCiudadano(): EvidenciasCiudadanoRepositoryInterface&MockInterface
{
    $evidencias = Mockery::mock(EvidenciasCiudadanoRepositoryInterface::class);
    $evidencias->shouldReceive('porSolicitud')->andReturn(new Collection)->byDefault();

    return $evidencias;
}

/** Repositorio de solicitudes simulado. Por defecto: find(5) devuelve la solicitud del ciudadano 1. */
function mockSolicitudesEvidencia(): SolicitudRepositoryInterface&MockInterface
{
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('find')->with(5)->andReturnUsing(fn () => solicitudEvidencia())->byDefault();

    return $solicitudes;
}

/** Servicio real con repositorios simulados; si no se pasa alguno, se usa uno por defecto. */
function servicioEvidenciasCiudadano(
    ?EvidenciasCiudadanoRepositoryInterface $evidencias = null,
    ?SolicitudRepositoryInterface $solicitudes = null,
): EvidenciasCiudadanoService {
    return new EvidenciasCiudadanoService(
        $evidencias ?? mockEvidenciasCiudadano(),
        $solicitudes ?? mockSolicitudesEvidencia(),
    );
}

/** Hace que create() devuelva una evidencia con los mismos datos que recibió. */
function crearEvidenciaCiudadanoDevuelveLoRecibido(EvidenciasCiudadanoRepositoryInterface&MockInterface $evidencias, Closure $verifica): void
{
    $evidencias->shouldReceive('create')->once()
        ->withArgs($verifica)
        ->andReturnUsing(fn (array $d) => (new EvidenciasCiudadano)->forceFill($d));
}

/** Ejecuta la acción y devuelve los errores de validación (vacío si no hubo ninguno). */
function erroresEvidenciaCiudadano(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

test('guarda una foto jpg válida y registra la evidencia', function () {
    $evidencias = mockEvidenciasCiudadano();
    crearEvidenciaCiudadanoDevuelveLoRecibido($evidencias, fn (array $d) => $d['id_solicitud'] === 5
        && $d['tipo_archivo'] === 'imagen'
        && $d['fecha_evidencia'] === '2026-11-28'                          // hoy, si no se envía fecha
        && str_starts_with($d['ruta_archivo'], 'evidencias/ciudadano/')    // sin barra inicial
        && str_ends_with($d['ruta_archivo'], '.jpg'));

    $evidencia = servicioEvidenciasCiudadano($evidencias)
        ->agregar(5, 1, UploadedFile::fake()->image('foto.jpg'));

    expect($evidencia)->toBeInstanceOf(EvidenciasCiudadano::class);
    Storage::disk('public')->assertExists($evidencia->ruta_archivo);
});

test('guarda una foto png válida', function () {
    $evidencias = mockEvidenciasCiudadano();
    crearEvidenciaCiudadanoDevuelveLoRecibido($evidencias, fn (array $d) => str_ends_with($d['ruta_archivo'], '.png'));

    $evidencia = servicioEvidenciasCiudadano($evidencias)
        ->agregar(5, 1, UploadedFile::fake()->image('foto.png'));

    Storage::disk('public')->assertExists($evidencia->ruta_archivo);
});

test('una foto .jpeg se acepta y se guarda como jpg', function () {
    $evidencias = mockEvidenciasCiudadano();
    crearEvidenciaCiudadanoDevuelveLoRecibido($evidencias, fn (array $d) => str_ends_with($d['ruta_archivo'], '.jpg'));

    $evidencia = servicioEvidenciasCiudadano($evidencias)
        ->agregar(5, 1, UploadedFile::fake()->image('foto.jpeg'));

    Storage::disk('public')->assertExists($evidencia->ruta_archivo);
});

test('rechaza los archivos que no son jpg ni png', function (string $nombre) {
    $evidencias = mockEvidenciasCiudadano();
    $evidencias->shouldNotReceive('create');

    $errores = erroresEvidenciaCiudadano(
        fn () => servicioEvidenciasCiudadano($evidencias)->agregar(5, 1, UploadedFile::fake()->create($nombre, 100))
    );

    expect($errores)->toBe(['archivo' => ['El archivo debe ser una foto (jpg, png).']]);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with(['foto.gif', 'documento.pdf']);

test('acepta una foto de exactamente 20 MB', function () {
    $evidencias = mockEvidenciasCiudadano();
    crearEvidenciaCiudadanoDevuelveLoRecibido($evidencias, fn (array $d) => true);

    $foto = UploadedFile::fake()->image('foto.jpg')->size(20480);   // 20480 KB = 20 MB

    $evidencia = servicioEvidenciasCiudadano($evidencias)->agregar(5, 1, $foto);

    expect($evidencia)->toBeInstanceOf(EvidenciasCiudadano::class);
});

test('rechaza una foto de 20481 KB (un poco más de 20 MB)', function () {
    $evidencias = mockEvidenciasCiudadano();
    $evidencias->shouldNotReceive('create');

    $foto = UploadedFile::fake()->image('foto.jpg')->size(20481);

    $errores = erroresEvidenciaCiudadano(fn () => servicioEvidenciasCiudadano($evidencias)->agregar(5, 1, $foto));

    expect($errores)->toBe(['archivo' => ['Las fotos de una solicitud no pueden pesar más de 20 MB en total.']]);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('solo el dueño de la solicitud puede adjuntar evidencias (403)', function () {
    $evidencias = mockEvidenciasCiudadano();
    $evidencias->shouldNotReceive('create');

    expect(fn () => servicioEvidenciasCiudadano($evidencias)->agregar(5, 2, UploadedFile::fake()->image('foto.jpg')))
        ->toThrow(AuthorizationException::class, 'Solo quien creó la solicitud puede adjuntar evidencias.');

    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('rechaza una fecha anterior a la fecha del reporte', function () {
    $evidencias = mockEvidenciasCiudadano();
    $evidencias->shouldNotReceive('create');

    $errores = erroresEvidenciaCiudadano(
        fn () => servicioEvidenciasCiudadano($evidencias)->agregar(5, 1, UploadedFile::fake()->image('foto.jpg'), '2026-11-19')
    );

    expect($errores)->toBe([
        'fecha_evidencia' => ['La fecha de la evidencia no puede ser anterior a la fecha del reporte.'],
    ]);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('acepta una fecha igual a la fecha del reporte', function () {
    $evidencias = mockEvidenciasCiudadano();
    crearEvidenciaCiudadanoDevuelveLoRecibido($evidencias, fn (array $d) => $d['fecha_evidencia'] === '2026-11-20');

    servicioEvidenciasCiudadano($evidencias)->agregar(5, 1, UploadedFile::fake()->image('foto.jpg'), '2026-11-20');
});

test('una fecha vacía se trata como hoy', function () {
    $evidencias = mockEvidenciasCiudadano();
    crearEvidenciaCiudadanoDevuelveLoRecibido($evidencias, fn (array $d) => $d['fecha_evidencia'] === '2026-11-28');

    servicioEvidenciasCiudadano($evidencias)->agregar(5, 1, UploadedFile::fake()->image('foto.jpg'), '   ');
});

test('junta todos los errores en una sola excepción', function () {
    $evidencias = mockEvidenciasCiudadano();
    $evidencias->shouldNotReceive('create');

    $errores = erroresEvidenciaCiudadano(
        fn () => servicioEvidenciasCiudadano($evidencias)->agregar(5, 1, UploadedFile::fake()->create('foto.gif', 100), '2026-11-19')
    );

    expect($errores)->toHaveKeys(['archivo', 'fecha_evidencia']);
});

test('si el repositorio falla al guardar, borra el archivo y relanza el error', function () {
    $evidencias = mockEvidenciasCiudadano();
    $evidencias->shouldReceive('create')->once()->andThrow(new RuntimeException('Falla la base de datos'));

    expect(fn () => servicioEvidenciasCiudadano($evidencias)->agregar(5, 1, UploadedFile::fake()->image('foto.jpg')))
        ->toThrow(RuntimeException::class, 'Falla la base de datos');

    // El archivo ya se había guardado en el disco; no debe quedar huérfano.
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('al agregar lanza 404 si la solicitud no existe', function () {
    $solicitudes = mockSolicitudesEvidencia();
    $solicitudes->shouldReceive('find')->with(99)->andReturnNull();

    servicioEvidenciasCiudadano(solicitudes: $solicitudes)
        ->agregar(99, 1, UploadedFile::fake()->image('foto.jpg'));
})->throws(ModelNotFoundException::class);

test('listarPorSolicitud entrega las evidencias del repositorio', function () {
    $lista = new Collection([new EvidenciasCiudadano]);
    $evidencias = mockEvidenciasCiudadano();
    $evidencias->shouldReceive('porSolicitud')->with(5)->once()->andReturn($lista);

    expect(servicioEvidenciasCiudadano($evidencias)->listarPorSolicitud(5))->toBe($lista);
});
