<?php

/*
|--------------------------------------------------------------------------
| Pruebas del comando nopad:recalcular-prioridades
|--------------------------------------------------------------------------
|
| No usan MySQL: el service o el repositorio se reemplazan por mocks.
|
|   - Las dos primeras pruebas aíslan el comando: reemplazan SolicitudService
|     y comprueban que lo llama y muestra su resultado.
|   - La tercera usa el SolicitudService real con un repositorio simulado,
|     para ver que el comando y el service quedan bien conectados.
|   - Las últimas comprueban que el comando existe y que está programado
|     cada hora (routes/console.php).
|
|   php artisan test --filter=RecalcularPrioridades
|
*/

use App\Models\Solicitud;
use App\Repositories\Contracts\SolicitudRepositoryInterface;
use App\Services\SolicitudService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

// No lleva uses(TestCase::class): tests/Pest.php ya asocia la carpeta
// tests/Feature con Tests\TestCase, que arranca Laravel en cada prueba.

afterEach(function () {
    // Devuelve el reloj a la normalidad para no afectar otras pruebas.
    Carbon::setTestNow();
});

test('el comando llama al service y muestra cuántas prioridades cambiaron', function () {
    $servicio = Mockery::mock(SolicitudService::class);
    $servicio->shouldReceive('recalcularPrioridades')->once()->andReturn(3);
    $this->app->instance(SolicitudService::class, $servicio);

    $this->artisan('nopad:recalcular-prioridades')
        ->expectsOutputToContain('Prioridades actualizadas: 3')
        ->assertSuccessful();
});

test('si ninguna solicitud cambia, el comando muestra 0 y termina bien', function () {
    $servicio = Mockery::mock(SolicitudService::class);
    $servicio->shouldReceive('recalcularPrioridades')->once()->andReturn(0);
    $this->app->instance(SolicitudService::class, $servicio);

    $this->artisan('nopad:recalcular-prioridades')
        ->expectsOutputToContain('Prioridades actualizadas: 0')
        ->assertSuccessful();
});

test('con el service real, el comando actualiza solo las solicitudes que cambian', function () {
    Carbon::setTestNow('2026-11-28 12:00:00');

    config([
        'nopad.prioridad_baja_horas' => 12,
        'nopad.prioridad_media_horas' => 24,
    ]);

    $hace = function (int $id, int $horas, string $prioridad): Solicitud {
        $inicio = Carbon::now()->subHours($horas);

        return (new Solicitud)->forceFill([
            'id_solicitud' => $id,
            'fecha_reporte' => $inicio->toDateString(),
            'hora_reporte' => $inicio->format('H:i:s'),
            'prioridad' => $prioridad,
            'estado_solicitud' => 'pendiente',
        ]);
    };

    $solicitudes = Mockery::mock(SolicitudRepositoryInterface::class);
    $solicitudes->shouldReceive('porEstado')->with('pendiente')->once()->andReturn(new Collection([
        $hace(1, 5, 'baja'),     // ya es baja: no cambia
        $hace(2, 30, 'media'),   // lleva más de 24 h: pasa a alta
    ]));
    $solicitudes->shouldReceive('update')->with(2, ['prioridad' => 'alta'])->once()->andReturn(new Solicitud);
    $solicitudes->shouldNotReceive('update')->with(1, Mockery::any());
    $this->app->instance(SolicitudRepositoryInterface::class, $solicitudes);

    $this->artisan('nopad:recalcular-prioridades')
        ->expectsOutputToContain('Prioridades actualizadas: 1')
        ->assertSuccessful();
});

test('el comando está registrado en Artisan', function () {
    expect(Artisan::all())->toHaveKey('nopad:recalcular-prioridades');
});

test('el comando está programado para correr cada hora', function () {
    Artisan::call('schedule:list');

    expect(Artisan::output())
        ->toContain('nopad:recalcular-prioridades')
        ->toContain('0 * * * *');   // minuto 0 de cada hora
});
