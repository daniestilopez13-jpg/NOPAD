<?php

/*
|--------------------------------------------------------------------------
| SolicitudRepository: consultas del reporte de solicitudes (módulo 5b)
|--------------------------------------------------------------------------
|
| Usa el repositorio REAL sobre el SQLite en memoria de phpunit.xml. Cada
| prueba crea solo las tablas que necesita, con las columnas del script 1
| (sin claves foráneas). No toca MySQL ni db_nopad.
|
|   php artisan test --filter=SolicitudReporteRepositoryTest
|
*/

use App\Models\Solicitud;
use App\Repositories\Eloquent\SolicitudRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    expect(DB::connection()->getDriverName())->toBe('sqlite');

    Schema::create('t_ciudadano', function (Blueprint $tabla) {
        $tabla->increments('id_ciudadano');
        $tabla->unsignedInteger('id_rol');
        $tabla->string('nombre_ciudadano', 80);
        $tabla->string('apellido_ciudadano', 80);
        $tabla->string('telefono_ciudadano', 20)->nullable();
        $tabla->string('email_ciudadano', 120);
        $tabla->string('contrasena_ciudadano', 255);
        $tabla->unsignedTinyInteger('estado_ciudadano')->default(1);
    });

    Schema::create('t_residuo', function (Blueprint $tabla) {
        $tabla->increments('id_tipo_residuo');
        $tabla->string('nombre_tipo_residuo', 80);
        $tabla->string('descripcion', 255)->nullable();
    });

    Schema::create('t_empresas_recolectoras', function (Blueprint $tabla) {
        $tabla->increments('id_empresas');
        $tabla->unsignedInteger('id_tipo_residuo');
        $tabla->string('nombre', 120);
        $tabla->string('telefono', 20)->nullable();
        $tabla->string('correo', 120)->nullable();
        $tabla->string('nit', 20);
    });

    Schema::create('t_solicitud', function (Blueprint $tabla) {
        $tabla->increments('id_solicitud');
        $tabla->unsignedInteger('id_ciudadano');
        $tabla->unsignedInteger('id_residuo');
        $tabla->date('fecha_reporte');
        $tabla->string('direccion', 150);
        $tabla->time('hora_reporte');
        $tabla->string('descripcion', 250)->nullable();
        $tabla->string('upz', 60)->nullable();
        $tabla->date('fecha_cierre')->nullable();
        $tabla->string('prioridad', 10)->default('media');
        $tabla->string('estado_solicitud', 15)->default('pendiente');
    });

    Schema::create('t_tramite', function (Blueprint $tabla) {
        $tabla->increments('id_tramite');
        $tabla->unsignedInteger('id_solicitud');
        $tabla->unsignedInteger('id_empresas');
        $tabla->string('observaciones', 500)->nullable();
        $tabla->dateTime('fecha_creacion');
        $tabla->dateTime('fecha_limite');
        $tabla->string('estado_tramite', 15)->default('asignado');
    });

    Schema::create('t_calificacion_servicio', function (Blueprint $tabla) {
        $tabla->increments('id_calificacion');
        $tabla->unsignedInteger('id_solicitud')->unique();
        $tabla->unsignedTinyInteger('puntuacion');
        $tabla->string('comentario', 300)->nullable();
        $tabla->date('fecha_calificacion');
    });

    DB::table('t_ciudadano')->insert([
        'id_ciudadano' => 1,
        'id_rol' => 1,
        'nombre_ciudadano' => 'Ana',
        'apellido_ciudadano' => 'Pérez',
        'telefono_ciudadano' => '3001234567',
        'email_ciudadano' => 'ana@example.test',
        'contrasena_ciudadano' => 'x',
    ]);
    DB::table('t_residuo')->insert([
        ['id_tipo_residuo' => 1, 'nombre_tipo_residuo' => 'Ordinarios'],
        ['id_tipo_residuo' => 2, 'nombre_tipo_residuo' => 'Especiales'],
    ]);
    DB::table('t_empresas_recolectoras')->insert([
        ['id_empresas' => 1, 'id_tipo_residuo' => 1, 'nombre' => 'PromoAmbiental', 'nit' => '900000001-1'],
        ['id_empresas' => 2, 'id_tipo_residuo' => 1, 'nombre' => 'Otra Empresa', 'nit' => '900000003-3'],
    ]);
});

function reporteRepositorio(): SolicitudRepository
{
    return new SolicitudRepository(new Solicitud);
}

/**
 * @return array{estado: ?string, desde: string, hasta: string}
 */
function reporteFiltros(string $desde = '2026-12-01', string $hasta = '2026-12-31', ?string $estado = null): array
{
    return ['estado' => $estado, 'desde' => $desde, 'hasta' => $hasta];
}

/**
 * Inserta una solicitud del ciudadano 1 y devuelve su id.
 *
 * @param  array<string, mixed>  $datos  columnas que cambian respecto a los valores por defecto.
 */
function reporteSolicitud(array $datos = []): int
{
    return DB::table('t_solicitud')->insertGetId(array_merge([
        'id_ciudadano' => 1,
        'id_residuo' => 1,
        'fecha_reporte' => '2026-12-10',
        'direccion' => 'Calle 1 # 2-3',
        'hora_reporte' => '10:00:00',
        'upz' => 'Chapinero',
        'estado_solicitud' => 'pendiente',
    ], $datos));
}

function reporteCalificacion(int $idSolicitud, int $puntuacion): void
{
    DB::table('t_calificacion_servicio')->insert([
        'id_solicitud' => $idSolicitud,
        'puntuacion' => $puntuacion,
        'fecha_calificacion' => '2026-12-20',
    ]);
}

/**
 * Ids de las solicitudes que devuelve recorrerReporte(), en su orden.
 *
 * @param  array{estado: ?string, desde: string, hasta: string}  $filtros
 * @return list<int>
 */
function reporteIds(array $filtros): array
{
    return reporteRepositorio()->recorrerReporte($filtros)
        ->map(fn (Solicitud $solicitud): int => (int) $solicitud->id_solicitud)
        ->values()
        ->all();
}

test('filtra por rango de fechas incluyendo los dos bordes', function () {
    reporteSolicitud(['fecha_reporte' => '2026-11-30']);
    $primerDia = reporteSolicitud(['fecha_reporte' => '2026-12-01']);
    $mitad = reporteSolicitud(['fecha_reporte' => '2026-12-15']);
    $ultimoDia = reporteSolicitud(['fecha_reporte' => '2026-12-31']);
    reporteSolicitud(['fecha_reporte' => '2027-01-01']);

    expect(reporteIds(reporteFiltros()))->toBe([$primerDia, $mitad, $ultimoDia]);
});

test('filtra por estado y sin estado trae todos', function () {
    $pendiente = reporteSolicitud(['estado_solicitud' => 'pendiente']);
    $cerrada = reporteSolicitud(['estado_solicitud' => 'cerrada']);

    expect(reporteIds(reporteFiltros(estado: 'cerrada')))->toBe([$cerrada])
        ->and(reporteIds(reporteFiltros()))->toBe([$pendiente, $cerrada]);
});

test('ordena por fecha, hora e id de solicitud', function () {
    $dia2 = reporteSolicitud(['fecha_reporte' => '2026-12-02', 'hora_reporte' => '08:00:00']);
    $dia1Tarde = reporteSolicitud(['fecha_reporte' => '2026-12-01', 'hora_reporte' => '15:00:00']);
    $dia1MananaA = reporteSolicitud(['fecha_reporte' => '2026-12-01', 'hora_reporte' => '09:00:00']);
    $dia1MananaB = reporteSolicitud(['fecha_reporte' => '2026-12-01', 'hora_reporte' => '09:00:00']);

    expect(reporteIds(reporteFiltros()))->toBe([$dia1MananaA, $dia1MananaB, $dia1Tarde, $dia2]);
});

test('pagina de a 20 solicitudes', function () {
    foreach (range(1, 25) as $dia) {
        reporteSolicitud(['fecha_reporte' => sprintf('2026-12-%02d', $dia)]);
    }

    $pagina = reporteRepositorio()->paginarReporte(reporteFiltros());

    expect($pagina->items())->toHaveCount(20)
        ->and($pagina->total())->toBe(25)
        ->and($pagina->perPage())->toBe(20)
        ->and($pagina->lastPage())->toBe(2);
});

test('carga las relaciones del reporte y el ciudadano sin email ni teléfono', function () {
    $id = reporteSolicitud(['id_residuo' => 2, 'estado_solicitud' => 'cerrada']);
    DB::table('t_tramite')->insert([
        ['id_solicitud' => $id, 'id_empresas' => 1, 'fecha_creacion' => '2026-12-10 11:00:00', 'fecha_limite' => '2026-12-11 23:00:00', 'estado_tramite' => 'cancelado'],
        ['id_solicitud' => $id, 'id_empresas' => 2, 'fecha_creacion' => '2026-12-11 08:00:00', 'fecha_limite' => '2026-12-12 20:00:00', 'estado_tramite' => 'finalizado'],
    ]);
    reporteCalificacion($id, 4);

    $solicitud = reporteRepositorio()->recorrerReporte(reporteFiltros())->first();

    expect($solicitud->relationLoaded('ciudadano'))->toBeTrue()
        ->and($solicitud->relationLoaded('residuo'))->toBeTrue()
        ->and($solicitud->relationLoaded('tramites'))->toBeTrue()
        ->and($solicitud->relationLoaded('calificacion'))->toBeTrue()
        ->and(array_keys($solicitud->ciudadano->getAttributes()))
        ->toBe(['id_ciudadano', 'nombre_ciudadano', 'apellido_ciudadano'])
        ->and($solicitud->residuo->nombre_tipo_residuo)->toBe('Especiales')
        ->and($solicitud->tramites->pluck('estado_tramite')->all())->toBe(['cancelado', 'finalizado'])
        ->and($solicitud->tramites->last()->empresa->nombre)->toBe('Otra Empresa')
        ->and((int) $solicitud->calificacion->puntuacion)->toBe(4);
});

test('cuenta por estado, por residuo y por UPZ respetando los filtros', function () {
    reporteSolicitud(['estado_solicitud' => 'pendiente', 'id_residuo' => 1, 'upz' => 'Chapinero']);
    reporteSolicitud(['estado_solicitud' => 'cerrada', 'id_residuo' => 2, 'upz' => 'Chapinero']);
    reporteSolicitud(['estado_solicitud' => 'cerrada', 'id_residuo' => 1, 'upz' => null]);
    reporteSolicitud(['estado_solicitud' => 'cancelada', 'fecha_reporte' => '2027-01-05']);

    $repositorio = reporteRepositorio();

    expect($repositorio->contarPor('estado_solicitud', reporteFiltros()))->toEqual(['cerrada' => 2, 'pendiente' => 1])
        ->and($repositorio->contarPor('id_residuo', reporteFiltros()))->toEqual([1 => 2, 2 => 1])
        ->and($repositorio->contarPor('upz', reporteFiltros()))->toEqual(['' => 1, 'Chapinero' => 2])
        ->and($repositorio->contarPor('estado_solicitud', reporteFiltros(estado: 'cerrada')))->toEqual(['cerrada' => 2]);
});

test('contarPor rechaza una columna que no está permitida', function (string $columna) {
    expect(fn () => reporteRepositorio()->contarPor($columna, reporteFiltros()))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'columna con datos personales' => ['id_ciudadano'],
    'texto con SQL' => ['upz; DROP TABLE t_solicitud'],
]);

test('calcula el promedio de calificación de las solicitudes filtradas', function () {
    reporteCalificacion(reporteSolicitud(['estado_solicitud' => 'cerrada']), 5);
    reporteCalificacion(reporteSolicitud(['estado_solicitud' => 'cerrada']), 4);
    reporteCalificacion(reporteSolicitud(['estado_solicitud' => 'cerrada']), 4);
    reporteSolicitud(['estado_solicitud' => 'cerrada']);
    reporteCalificacion(reporteSolicitud(['estado_solicitud' => 'cerrada', 'fecha_reporte' => '2027-01-05']), 1);

    expect(reporteRepositorio()->promedioCalificacion(reporteFiltros()))->toBe(4.33);
});

test('un rango sin solicitudes devuelve listas vacías, conteos vacíos y promedio null', function () {
    reporteCalificacion(reporteSolicitud(['estado_solicitud' => 'cerrada']), 5);

    $repositorio = reporteRepositorio();
    $vacio = reporteFiltros('2025-01-01', '2025-12-31');

    expect($repositorio->paginarReporte($vacio)->total())->toBe(0)
        ->and($repositorio->recorrerReporte($vacio)->all())->toBe([])
        ->and($repositorio->contarPor('estado_solicitud', $vacio))->toBe([])
        ->and($repositorio->contarPor('id_residuo', $vacio))->toBe([])
        ->and($repositorio->contarPor('upz', $vacio))->toBe([])
        ->and($repositorio->promedioCalificacion($vacio))->toBeNull();
});
