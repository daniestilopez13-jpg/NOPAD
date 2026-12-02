<?php

/*
|--------------------------------------------------------------------------
| Pruebas de los límites acumulados de fotos (EvidenciasCiudadanoService)
|--------------------------------------------------------------------------
|
| Por solicitud, contando las fotos ya guardadas más las nuevas:
| máximo 3 fotos y máximo 20 MB en total. Se guardan todas o ninguna.
| No usan MySQL (repositorios simulados) ni el disco real (Storage::fake).
|
|   php artisan test --filter=EvidenciasCiudadanoLimites
|
*/

use App\Models\EvidenciasCiudadano;
use App\Models\Solicitud;
use App\Repositories\Contracts\EvidenciasCiudadanoRepositoryInterface;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Services\EvidenciasCiudadanoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

const MB_LIMITES = 1024 * 1024;

beforeEach(function () {
    Carbon::setTestNow('2026-11-28 12:00:00');
    Storage::fake('public');

    config([
        'nopad.evidencias_disco' => 'public',
        'nopad.evidencias_ciudadano_dir' => 'evidencias/ciudadano',
        'nopad.evidencia_extensiones' => ['jpg', 'png'],
        'nopad.evidencias_ciudadano_max_fotos' => 3,
        'nopad.evidencias_ciudadano_max_bytes_total' => 20 * MB_LIMITES,
        'nopad.evidencia_tipo' => 'imagen',
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Repositorio de evidencias simulado con las fotos ya guardadas de la solicitud 5.
 * Cada ruta se escribe en el disco falso con el peso indicado (en bytes);
 * un peso null deja la evidencia registrada pero sin archivo en el disco.
 *
 * @param  array<string, int|null>  $guardadas  ruta => bytes
 */
function mockEvidenciasLimites(array $guardadas = []): EvidenciasCiudadanoRepositoryInterface&MockInterface
{
    $lista = new Collection;

    foreach ($guardadas as $ruta => $bytes) {
        if ($bytes !== null) {
            Storage::disk('public')->put($ruta, str_repeat('a', $bytes));
        }

        $lista->push((new EvidenciasCiudadano)->forceFill(['ruta_archivo' => $ruta]));
    }

    $evidencias = Mockery::mock(EvidenciasCiudadanoRepositoryInterface::class);
    $evidencias->shouldReceive('porSolicitud')->with(5)->andReturn($lista);

    return $evidencias;
}

/** Servicio real: la solicitud 5 es del ciudadano 1, reportada el 2026-11-20. */
function servicioEvidenciasLimites(EvidenciasCiudadanoRepositoryInterface $evidencias): EvidenciasCiudadanoService
{
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('find')->with(5)->andReturnUsing(fn () => (new Solicitud)->forceFill([
        'id_solicitud' => 5,
        'id_ciudadano' => 1,
        'fecha_reporte' => '2026-11-20',
    ]));

    return new EvidenciasCiudadanoService($evidencias, $solicitudes);
}

/** create() devuelve una evidencia con los datos que recibió. */
function crearEvidenciasLimites(EvidenciasCiudadanoRepositoryInterface&MockInterface $evidencias, int $veces): void
{
    $evidencias->shouldReceive('create')->times($veces)
        ->andReturnUsing(fn (array $d) => (new EvidenciasCiudadano)->forceFill($d));
}

/** Fotos falsas con el peso indicado en KB. */
function fotosLimites(int ...$kilobytes): array
{
    return array_map(fn (int $kb) => UploadedFile::fake()->image('foto.jpg')->size($kb), $kilobytes);
}

function erroresLimites(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

test('guarda 3 fotos de una vez', function () {
    $evidencias = mockEvidenciasLimites();
    crearEvidenciasLimites($evidencias, 3);

    $guardadas = servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(100, 100, 100));

    expect($guardadas)->toHaveCount(3)
        ->and(Storage::disk('public')->allFiles('evidencias/ciudadano'))->toHaveCount(3);
});

test('rechaza 4 fotos de una vez sin guardar ninguna', function () {
    $evidencias = mockEvidenciasLimites();
    $evidencias->shouldNotReceive('create');

    $errores = erroresLimites(fn () => servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(10, 10, 10, 10)));

    expect($errores)->toBe(['archivo' => ['Una solicitud puede tener máximo 3 fotos. Ya tiene 0.']])
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('cuenta las fotos ya guardadas: con 2 guardadas acepta 1 más', function () {
    $evidencias = mockEvidenciasLimites(['evidencias/ciudadano/a.jpg' => 100, 'evidencias/ciudadano/b.jpg' => 100]);
    crearEvidenciasLimites($evidencias, 1);

    expect(servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(100)))->toHaveCount(1);
});

test('cuenta las fotos ya guardadas: con 2 guardadas rechaza 2 más', function () {
    $evidencias = mockEvidenciasLimites(['evidencias/ciudadano/a.jpg' => 100, 'evidencias/ciudadano/b.jpg' => 100]);
    $evidencias->shouldNotReceive('create');

    $errores = erroresLimites(fn () => servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(100, 100)));

    expect($errores)->toBe(['archivo' => ['Una solicitud puede tener máximo 3 fotos. Ya tiene 2.']]);
});

test('acepta varias fotos nuevas que suman exactamente 20 MB', function () {
    $evidencias = mockEvidenciasLimites();
    crearEvidenciasLimites($evidencias, 2);

    expect(servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(10240, 10240)))->toHaveCount(2);
});

test('rechaza fotos nuevas que suman más de 20 MB', function () {
    $evidencias = mockEvidenciasLimites();
    $evidencias->shouldNotReceive('create');

    $errores = erroresLimites(fn () => servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(10240, 10241)));

    expect($errores)->toBe(['archivo' => ['Las fotos de una solicitud no pueden pesar más de 20 MB en total.']])
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('suma el peso de las fotos ya guardadas', function (int $kbNueva, bool $aceptada) {
    $evidencias = mockEvidenciasLimites(['evidencias/ciudadano/vieja.jpg' => 15 * MB_LIMITES]);

    if ($aceptada) {
        crearEvidenciasLimites($evidencias, 1);
    } else {
        $evidencias->shouldNotReceive('create');
    }

    $errores = erroresLimites(fn () => servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites($kbNueva)));

    expect($errores === [])->toBe($aceptada);
})->with([
    '15 MB guardados + 5 MB = 20 MB' => [5 * 1024, true],
    '15 MB guardados + 5 MB y 1 KB' => [5 * 1024 + 1, false],
]);

test('una foto registrada cuyo archivo ya no existe cuenta 0 bytes', function () {
    $evidencias = mockEvidenciasLimites(['evidencias/ciudadano/perdida.jpg' => null]);
    crearEvidenciasLimites($evidencias, 1);

    expect(servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(20 * 1024)))->toHaveCount(1);
});

test('si una foto falla al registrarse, borra todas las de esa llamada y relanza el error', function () {
    $evidencias = mockEvidenciasLimites();
    $evidencias->shouldReceive('create')->twice()->andReturnUsing(function (array $d) {
        static $llamadas = 0;

        if (++$llamadas === 2) {
            throw new RuntimeException('Falla la base de datos');
        }

        return (new EvidenciasCiudadano)->forceFill($d);
    });

    expect(fn () => servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(100, 100, 100)))
        ->toThrow(RuntimeException::class, 'Falla la base de datos');

    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('no borra las fotos que ya estaban guardadas si falla una nueva', function () {
    $evidencias = mockEvidenciasLimites(['evidencias/ciudadano/vieja.jpg' => 100]);
    $evidencias->shouldReceive('create')->once()->andThrow(new RuntimeException('Falla la base de datos'));

    expect(fn () => servicioEvidenciasLimites($evidencias)->agregarVarias(5, 1, fotosLimites(100)))
        ->toThrow(RuntimeException::class);

    expect(Storage::disk('public')->allFiles())->toBe(['evidencias/ciudadano/vieja.jpg']);
});

test('bytesGuardados suma el peso de las fotos guardadas en el disco', function () {
    $evidencias = mockEvidenciasLimites([
        'evidencias/ciudadano/a.jpg' => 1000,
        'evidencias/ciudadano/b.jpg' => 234,
        'evidencias/ciudadano/perdida.jpg' => null,
    ]);

    expect(servicioEvidenciasLimites($evidencias)->bytesGuardados(5))->toBe(1234);
});

test('solo el dueño puede subir varias fotos (403)', function () {
    $evidencias = mockEvidenciasLimites();
    $evidencias->shouldNotReceive('create');

    expect(fn () => servicioEvidenciasLimites($evidencias)->agregarVarias(5, 2, fotosLimites(100)))
        ->toThrow(AuthorizationException::class, 'Solo quien creó la solicitud puede adjuntar evidencias.');
});
