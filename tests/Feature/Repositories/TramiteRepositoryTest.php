<?php

/*
|--------------------------------------------------------------------------
| TramiteRepository: bandeja del operativo (trámites en curso)
|--------------------------------------------------------------------------
|
| Usa el repositorio REAL sobre el SQLite en memoria de phpunit.xml. Cada
| prueba crea solo las tablas que necesita, con las columnas del script 1
| (sin claves foráneas). No toca MySQL ni db_nopad.
|
|   php artisan test --filter=TramiteRepositoryTest
|
*/

use App\Repositories\Eloquent\TramiteRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    expect(DB::connection()->getDriverName())->toBe('sqlite');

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

    DB::table('t_residuo')->insert(['id_tipo_residuo' => 1, 'nombre_tipo_residuo' => 'Ordinarios']);
    DB::table('t_empresas_recolectoras')->insert([
        'id_empresas' => 1, 'id_tipo_residuo' => 1, 'nombre' => 'PromoAmbiental', 'nit' => '900',
    ]);
});

/** Inserta una solicitud con su fecha y hora de reporte. */
function trSolicitud(int $id, string $fecha, string $hora, string $estado): void
{
    DB::table('t_solicitud')->insert([
        'id_solicitud' => $id,
        'id_ciudadano' => 1,
        'id_residuo' => 1,
        'fecha_reporte' => $fecha,
        'hora_reporte' => $hora,
        'direccion' => 'Calle 1',
        'upz' => 'Chapinero',
        'estado_solicitud' => $estado,
    ]);
}

/** Inserta un trámite de la empresa 1. */
function trTramite(int $id, int $idSolicitud, string $estado): void
{
    DB::table('t_tramite')->insert([
        'id_tramite' => $id,
        'id_solicitud' => $idSolicitud,
        'id_empresas' => 1,
        'fecha_creacion' => '2026-12-01 09:00:00',
        'fecha_limite' => '2026-12-02 21:00:00',
        'estado_tramite' => $estado,
    ]);
}

test('enCurso entrega los trámites vigentes de solicitudes en proceso, la solicitud más antigua primero', function () {
    trSolicitud(1, '2026-12-02', '10:00:00', 'en_proceso');
    trTramite(11, 1, 'en_ejecucion');

    trSolicitud(2, '2026-12-01', '08:00:00', 'en_proceso');
    trTramite(12, 2, 'asignado');

    // Mismo día que la 2, pero más tarde: va después de ella.
    trSolicitud(3, '2026-12-01', '09:30:00', 'en_proceso');
    trTramite(13, 3, 'cancelado');   // un intento anterior que ya no cuenta
    trTramite(14, 3, 'asignado');

    // No salen: trámites cerrados y un trámite vigente cuya solicitud no está en proceso.
    trSolicitud(4, '2026-11-30', '07:00:00', 'atendida');
    trTramite(15, 4, 'finalizado');
    trSolicitud(5, '2026-11-30', '07:00:00', 'pendiente');
    trTramite(16, 5, 'asignado');

    $tramites = app(TramiteRepository::class)->enCurso(['asignado', 'en_ejecucion'], 'en_proceso');

    expect($tramites->pluck('id_tramite')->all())->toBe([12, 14, 11]);
});

test('enCurso trae la solicitud, su residuo y la empresa en un número fijo de consultas', function () {
    foreach (range(1, 5) as $id) {
        trSolicitud($id, '2026-12-0'.$id, '08:00:00', 'en_proceso');
        trTramite(10 + $id, $id, 'asignado');
    }

    DB::enableQueryLog();
    $tramites = app(TramiteRepository::class)->enCurso(['asignado', 'en_ejecucion'], 'en_proceso');

    // Acceder a las relaciones no debe disparar consultas nuevas.
    $tramites->each(fn ($tramite) => [
        $tramite->solicitud->residuo->nombre_tipo_residuo,
        $tramite->empresa->nombre,
    ]);

    // 1 de trámites + 1 de solicitudes + 1 de residuos + 1 de empresas, sin importar cuántos haya.
    expect(DB::getQueryLog())->toHaveCount(4);
    expect($tramites)->toHaveCount(5);
    expect($tramites->first()->solicitud->residuo->nombre_tipo_residuo)->toBe('Ordinarios');
    expect($tramites->first()->empresa->nombre)->toBe('PromoAmbiental');
});
