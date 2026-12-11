<?php

/*
|--------------------------------------------------------------------------
| CiudadanoRepository: listado de cuentas del administrador
|--------------------------------------------------------------------------
|
| Usa el repositorio REAL sobre el SQLite en memoria de phpunit.xml. Crea
| solo t_rol y t_ciudadano, con las columnas del script 1 (sin claves
| foráneas). No toca MySQL ni db_nopad.
|
|   php artisan test --filter=CiudadanoRepositoryTest
|
*/

use App\Models\Ciudadano;
use App\Repositories\Eloquent\CiudadanoRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    expect(DB::connection()->getDriverName())->toBe('sqlite');

    Schema::create('t_rol', function (Blueprint $tabla) {
        $tabla->increments('id_rol');
        $tabla->string('nombre_rol', 50);
        $tabla->string('descripcion_rol', 200)->nullable();
        $tabla->unsignedTinyInteger('estado_rol')->default(1);
    });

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

    DB::table('t_rol')->insert(['id_rol' => 1, 'nombre_rol' => 'ciudadano']);

    foreach ([['Ana', 1], ['Beto', 0], ['Carla', 1]] as [$nombre, $estado]) {
        DB::table('t_ciudadano')->insert([
            'id_rol' => 1,
            'nombre_ciudadano' => $nombre,
            'apellido_ciudadano' => 'Prueba',
            'email_ciudadano' => mb_strtolower($nombre).'@example.test',
            'contrasena_ciudadano' => 'x',
            'estado_ciudadano' => $estado,
        ]);
    }
});

function ciudadanosRepositorio(): CiudadanoRepository
{
    return new CiudadanoRepository(new Ciudadano);
}

test('buscar sin estado trae todas las cuentas', function () {
    $nombres = ciudadanosRepositorio()->buscar(null)->pluck('nombre_ciudadano')->all();

    expect($nombres)->toBe(['Ana', 'Beto', 'Carla']);
});

test('buscar filtra por estado', function (int $estado, array $esperados) {
    $nombres = ciudadanosRepositorio()->buscar(null, 15, $estado)->pluck('nombre_ciudadano')->all();

    expect($nombres)->toBe($esperados);
})->with([
    'activos' => [1, ['Ana', 'Carla']],
    'inactivos' => [0, ['Beto']],
]);

test('buscar combina el término con el estado', function () {
    $nombres = ciudadanosRepositorio()->buscar('carla', 15, 1)->pluck('nombre_ciudadano')->all();

    expect($nombres)->toBe(['Carla']);
});
