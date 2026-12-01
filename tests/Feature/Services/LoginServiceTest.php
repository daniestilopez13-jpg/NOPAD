<?php

/*
|--------------------------------------------------------------------------
| Pruebas del LoginService
|--------------------------------------------------------------------------
|
| Usan la base de datos MySQL REAL (la del .env), sin mocks:
| el ciudadano se guarda de verdad y el login lo busca con el repositorio Eloquent.
|
| Cada prueba corre dentro de una transacción que se deshace al terminar,
| así que no queda ningún registro de prueba guardado.
|
| Requiere MySQL encendido y los roles del script (t_rol con el id 1).
| Pertenecen al grupo "mysql":
|   php artisan test --filter=LoginService
|   php artisan test --exclude-group=mysql   (para saltarlas)
|
*/

use App\Models\Ciudadano;
use App\Services\LoginService;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;


beforeEach(function () {
    // phpunit.xml obliga a usar SQLite en memoria; aquí se cambia a MySQL
    // leyendo el nombre real de la base de datos del archivo .env.
    $env = Dotenv::parse(file_get_contents(base_path('.env')));

    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => $env['DB_DATABASE'],
    ]);
    DB::purge('mysql');

    // Se abre a mano (no con el trait DatabaseTransactions) porque el trait
    // la abriría antes de este beforeEach, sobre SQLite y no sobre MySQL.
    DB::connection('mysql')->beginTransaction();
})->group('mysql');

afterEach(function () {
    // Deshace todo lo que la prueba guardó.
    if (DB::connection('mysql')->transactionLevel() > 0) {
        DB::connection('mysql')->rollBack();
    }
});

/**
 * Guarda (dentro de la transacción) un ciudadano con contraseña '1234'.
 * El cast 'hashed' del modelo cifra la contraseña al guardar.
 */
function ciudadanoLogin(bool $activo = true): Ciudadano
{
    return Ciudadano::create([
        'id_rol' => config('nopad.rol_ciudadano_id'),
        'nombre_ciudadano' => 'Juan Pablo',
        'apellido_ciudadano' => 'Prueba',
        'email_ciudadano' => 'prueba.login@example.test',
        'contrasena_ciudadano' => '1234',
        'estado_ciudadano' => $activo ? config('nopad.estado_activo') : config('nopad.estado_inactivo'),
    ]);
}

test('inicia sesión con credenciales correctas y ciudadano activo', function () {
    $guardado = ciudadanoLogin();

    $ciudadano = app(LoginService::class)->login('prueba.login@example.test', '1234', '127.0.0.1');

    expect($ciudadano->id_ciudadano)->toBe($guardado->id_ciudadano)
        ->and(Auth::guard('ciudadano')->check())->toBeTrue()
        ->and(Auth::guard('ciudadano')->id())->toBe($guardado->id_ciudadano);
});

test('el email se acepta sin importar mayúsculas ni espacios', function () {
    ciudadanoLogin();

    $ciudadano = app(LoginService::class)->login(' Prueba.Login@Example.TEST ', '1234', '127.0.0.1');

    expect($ciudadano->email_ciudadano)->toBe('prueba.login@example.test');
});

test('rechaza credenciales incorrectas', function () {
    ciudadanoLogin();

    app(LoginService::class)->login('prueba.login@example.test', 'mala', '127.0.0.1');
})->throws(ValidationException::class, 'El email o la contraseña son incorrectos.');

test('rechaza a un ciudadano inactivo', function () {
    ciudadanoLogin(activo: false);

    try {
        app(LoginService::class)->login('prueba.login@example.test', '1234', '127.0.0.1');
    } finally {
        expect(Auth::guard('ciudadano')->check())->toBeFalse();
    }
})->throws(ValidationException::class, 'Tu cuenta está inactiva.');

test('bloquea después de 5 intentos fallidos', function () {
    ciudadanoLogin();
    $servicio = app(LoginService::class);

    foreach (range(1, 5) as $i) {
        try {
            $servicio->login('prueba.login@example.test', 'mala', '10.0.0.1');
        } catch (ValidationException) {
        }
    }

    // El sexto intento se bloquea aunque la contraseña sea la correcta.
    $servicio->login('prueba.login@example.test', '1234', '10.0.0.1');
})->throws(ValidationException::class, 'Demasiados intentos.');

test('ciudadanoActual devuelve al ciudadano con sesión abierta', function () {
    $guardado = ciudadanoLogin();
    $servicio = app(LoginService::class);
    $servicio->login('prueba.login@example.test', '1234', '127.0.0.1');

    expect($servicio->ciudadanoActual()->id_ciudadano)->toBe($guardado->id_ciudadano);
});

test('cierra la sesión', function () {
    ciudadanoLogin();
    $servicio = app(LoginService::class);
    $servicio->login('prueba.login@example.test', '1234', '127.0.0.1');

    $servicio->logout();

    expect($servicio->ciudadanoActual())->toBeNull();
});
