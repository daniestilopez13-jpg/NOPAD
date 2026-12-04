<?php

/*
|--------------------------------------------------------------------------
| EvidenciasCiudadanoService: todas las fotos o ninguna, también en la BD
|--------------------------------------------------------------------------
|
| A diferencia de EvidenciasCiudadanoLimitesTest (repositorio simulado), aquí
| se usa el repositorio REAL sobre el SQLite en memoria de phpunit.xml, para
| comprobar que si falla la segunda foto no queda en la tabla la fila de la
| primera apuntando a un archivo borrado. No toca MySQL ni db_nopad.
|
|   php artisan test --filter=EvidenciasCiudadanoTransaccionTest
|
*/

use App\Models\EvidenciasCiudadano;
use App\Models\Solicitud;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Repositories\Eloquent\EvidenciasCiudadanoRepository;
use App\Services\EvidenciasCiudadanoService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    expect(DB::connection()->getDriverName())->toBe('sqlite');

    Storage::fake('public');

    // Solo la tabla que usa el repositorio, con las columnas del script 1 (sin la FK).
    Schema::create('t_evidencias_ciudadano', function (Blueprint $tabla) {
        $tabla->increments('id_evidencias');
        $tabla->unsignedInteger('id_solicitud');
        $tabla->string('tipo_archivo', 20);
        $tabla->date('fecha_evidencia');
        $tabla->string('ruta_archivo', 255);
    });
});

/**
 * Repositorio real que falla al registrar la foto número $fallaEn
 * (0 = nunca falla). Las anteriores sí se insertan en la tabla.
 */
function repositorioEvidenciasQueFalla(int $fallaEn = 0): EvidenciasCiudadanoRepository
{
    return new class(new EvidenciasCiudadano, $fallaEn) extends EvidenciasCiudadanoRepository
    {
        private int $llamadas = 0;

        public function __construct(EvidenciasCiudadano $model, private int $fallaEn)
        {
            parent::__construct($model);
        }

        public function create(array $data): Model
        {
            if (++$this->llamadas === $this->fallaEn) {
                throw new RuntimeException('Falla al registrar la foto '.$this->llamadas);
            }

            return parent::create($data);
        }
    };
}

/** Servicio con el repositorio indicado y la solicitud 5 del ciudadano 1. */
function servicioEvidenciasTransaccion(EvidenciasCiudadanoRepository $evidencias): EvidenciasCiudadanoService
{
    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('find')->with(5)->andReturn(
        (new Solicitud)->forceFill(['id_solicitud' => 5, 'id_ciudadano' => 1, 'fecha_reporte' => '2026-12-01'])
    );

    return new EvidenciasCiudadanoService($evidencias, $solicitudes);
}

test('si falla la segunda foto no queda ninguna fila ni ningún archivo', function () {
    $servicio = servicioEvidenciasTransaccion(repositorioEvidenciasQueFalla(fallaEn: 2));

    expect(fn () => $servicio->agregarVarias(5, 1, [
        UploadedFile::fake()->image('primera.jpg'),
        UploadedFile::fake()->image('segunda.jpg'),
    ]))->toThrow(RuntimeException::class, 'Falla al registrar la foto 2');

    expect(DB::table('t_evidencias_ciudadano')->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('si no falla nada, guarda una fila y un archivo por foto', function () {
    $servicio = servicioEvidenciasTransaccion(repositorioEvidenciasQueFalla());

    $guardadas = $servicio->agregarVarias(5, 1, [
        UploadedFile::fake()->image('primera.jpg'),
        UploadedFile::fake()->image('segunda.jpg'),
    ]);

    expect($guardadas)->toHaveCount(2)
        ->and(DB::table('t_evidencias_ciudadano')->count())->toBe(2)
        ->and(Storage::disk('public')->allFiles())->toHaveCount(2);
});
