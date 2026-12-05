<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de ReporteController (reporte de solicitudes)
|--------------------------------------------------------------------------
|
| No usan MySQL: ReporteService es un mock parcial. Solo se simulan resumen()
| y paginar(); filtros(), encabezados() y fila() son los reales (no usan la
| base de datos). El usuario con sesión es un modelo en memoria. Fecha fija:
| 2026-12-04, así el rango por defecto es del 01/12/2026 al 04/12/2026.
|
|   php artisan test --filter=ReporteTest
|
*/

use App\Models\CalificacionServicio;
use App\Models\Ciudadano;
use App\Models\EmpresaRecolectora;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Models\Tramite;
use App\Services\ReporteService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Mockery\MockInterface;

beforeEach(function () {
    Carbon::setTestNow('2026-12-04 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Filtros por defecto con la fecha fija: del primer día del mes hasta hoy. */
function rhFiltrosPorDefecto(): array
{
    return ['estado' => null, 'desde' => '2026-12-01', 'hasta' => '2026-12-04'];
}

/** Solicitud en memoria con las relaciones que usa fila(). */
function rhSolicitud(array $cambios = []): Solicitud
{
    $solicitud = (new Solicitud)->forceFill(array_merge([
        'id_solicitud' => 5,
        'id_ciudadano' => 10,
        'id_residuo' => 1,
        'fecha_reporte' => '2026-12-01',
        'hora_reporte' => '08:30:00',
        'direccion' => 'Calle 60 # 5-10',
        'upz' => 'Pardo Rubio',
        'descripcion' => 'Bolsas en la esquina',
        'prioridad' => 'alta',
        'estado_solicitud' => 'cerrada',
        'fecha_cierre' => '2026-12-03',
    ], $cambios));

    $solicitud->setRelation('ciudadano', (new Ciudadano)->forceFill([
        'nombre_ciudadano' => 'Luis',
        'apellido_ciudadano' => 'Reportero',
        'email_ciudadano' => 'luis@example.test',
    ]));
    $solicitud->setRelation('residuo', (new Residuo)->forceFill(['nombre_tipo_residuo' => 'Ordinarios']));

    $tramite = (new Tramite)->forceFill(['id_tramite' => 7, 'estado_tramite' => 'en_ejecucion']);
    $tramite->setRelation('empresa', (new EmpresaRecolectora)->forceFill(['nombre' => 'PromoAmbiental']));
    $solicitud->setRelation('tramites', new Collection([$tramite]));

    $solicitud->setRelation('calificacion', (new CalificacionServicio)->forceFill(['puntuacion' => 4]));

    return $solicitud;
}

/** Resumen como lo entrega ReporteService::resumen(). */
function rhResumen(int $total = 1, ?float $promedio = 4.0): array
{
    return [
        'total' => $total,
        'por_estado' => ['pendiente' => 0, 'en proceso' => 0, 'atendida' => 0, 'cerrada' => $total, 'cancelada' => 0],
        'por_residuo' => ['Ordinarios' => $total, 'Especiales' => 0],
        'por_upz' => ['El Refugio' => 0, 'Pardo Rubio' => $total],
        'promedio_calificacion' => $promedio,
    ];
}

/** Página de solicitudes como la entrega ReporteService::paginar(). */
function rhPagina(array $solicitudes, ?int $total = null, int $pagina = 1): LengthAwarePaginator
{
    return new LengthAwarePaginator(
        $solicitudes,
        $total ?? count($solicitudes),
        20,
        $pagina,
        ['path' => route('reportes.solicitudes.index')],
    );
}

/** Simula resumen() y paginar() esperando estos filtros. */
function rhSimularReporte(array $filtros, array $resumen, LengthAwarePaginator $pagina): void
{
    test()->partialMock(ReporteService::class, function (MockInterface $mock) use ($filtros, $resumen, $pagina) {
        $mock->shouldReceive('resumen')->once()->with($filtros)->andReturn($resumen);
        $mock->shouldReceive('paginar')->once()->with($filtros)->andReturn($pagina);
    });
}

/** El Service no debe consultar nada (los filtros no pasaron). */
function rhSinConsultas(): void
{
    test()->partialMock(ReporteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('resumen');
        $mock->shouldNotReceive('paginar');
    });
}

// ---------------------------------------------------------------------------
// Acceso
// ---------------------------------------------------------------------------

test('sin sesión, el reporte manda al login', function () {
    $this->get(route('reportes.solicitudes.index'))->assertRedirect(route('login'));
});

test('el ciudadano y el operativo no entran al reporte (403)', function (string $rol) {
    rhSinConsultas();

    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('reportes.solicitudes.index'))
        ->assertRedirect(route('error', 403));
})->with(['ciudadano', 'operativo']);

// ---------------------------------------------------------------------------
// Pantalla
// ---------------------------------------------------------------------------

test('el gestor y el administrador ven el resumen y la tabla del mes en curso', function (string $rol) {
    rhSimularReporte(rhFiltrosPorDefecto(), rhResumen(), rhPagina([rhSolicitud()]));

    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('reportes.solicitudes.index'))
        ->assertOk()
        ->assertSee('Reporte de solicitudes')
        ->assertSee('Del 01/12/2026 al 04/12/2026')
        ->assertSee('value="2026-12-01"', false)
        ->assertSee('value="2026-12-04"', false)
        ->assertSee('Total de solicitudes')
        ->assertSee('4,00 de 5')
        ->assertSee('<td data-label="Cerrada">1</td>', false)
        ->assertSee('Ordinarios')
        ->assertSee('El Refugio')
        ->assertSee('Empresa (último trámite)')
        ->assertSee('Luis Reportero')
        ->assertSee('01/12/2026')
        ->assertSee('08:30')
        ->assertSee('Calle 60 # 5-10')
        ->assertSee('en ejecucion')
        ->assertSee('PromoAmbiental')
        ->assertSee('03/12/2026')
        ->assertDontSee('luis@example.test')
        ->assertDontSee('Bolsas en la esquina');
})->with(['gestor', 'administrador']);

test('los filtros elegidos llegan al Service y se conservan en la paginación', function () {
    $filtros = ['estado' => 'cerrada', 'desde' => '2026-11-01', 'hasta' => '2026-11-30'];
    $solicitudes = array_fill(0, 20, rhSolicitud());
    rhSimularReporte($filtros, rhResumen(45), rhPagina($solicitudes, 45));

    $html = $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('reportes.solicitudes.index', $filtros))
        ->assertOk()
        ->assertSee('Página 1 de 3')
        ->assertSee('<option value="cerrada" selected>', false)
        ->getContent();

    expect($html)->toContain('estado=cerrada')
        ->toContain('desde=2026-11-01')
        ->toContain('hasta=2026-11-30')
        ->toContain('page=2');
});

test('sin solicitudes en el rango lo dice y no muestra la tabla', function () {
    rhSimularReporte(rhFiltrosPorDefecto(), rhResumen(0, null), rhPagina([]));

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('reportes.solicitudes.index'))
        ->assertOk()
        ->assertSee('No hay solicitudes en este rango.')
        ->assertSee('Sin calificaciones')
        ->assertDontSee('Empresa (último trámite)');
});

// ---------------------------------------------------------------------------
// Filtros inválidos: vuelven al reporte sin filtros con el error
// ---------------------------------------------------------------------------

test('un filtro inválido vuelve al reporte con el error', function (array $consulta, string $campo, string $mensaje) {
    rhSinConsultas();

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('reportes.solicitudes.index', $consulta))
        ->assertRedirect(route('reportes.solicitudes.index'))
        ->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'estado que no existe' => [['estado' => 'borrada'], 'estado', 'Elige un estado de la lista.'],
    'fecha mal escrita' => [['desde' => '01/12/2026'], 'desde', 'La fecha inicial no es válida.'],
    'fecha futura' => [['hasta' => '2026-12-05'], 'hasta', 'La fecha final no puede ser posterior a hoy.'],
    'rango al revés' => [['desde' => '2026-12-03', 'hasta' => '2026-12-02'], 'hasta', 'La fecha final debe ser igual o posterior a la inicial.'],
    'más de 366 días' => [['desde' => '2025-12-03', 'hasta' => '2026-12-04'], 'hasta', 'El rango del reporte no puede superar 366 días.'],
]);

// ---------------------------------------------------------------------------
// Descarga en Excel
// ---------------------------------------------------------------------------

test('la pantalla tiene el botón de Excel con los mismos filtros', function () {
    $filtros = ['estado' => 'cerrada', 'desde' => '2026-11-01', 'hasta' => '2026-11-30'];
    rhSimularReporte($filtros, rhResumen(), rhPagina([rhSolicitud()]));

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('reportes.solicitudes.index', $filtros))
        ->assertOk()
        ->assertSee('Descargar Excel')
        ->assertSee('href="'.e(route('reportes.solicitudes.excel', $filtros)).'"', false);
});

test('el gestor y el administrador descargan el reporte en .xlsx', function (string $rol) {
    $filtros = ['estado' => 'cerrada', 'desde' => '2026-11-01', 'hasta' => '2026-11-30'];
    test()->partialMock(ReporteService::class, function (MockInterface $mock) use ($filtros) {
        $mock->shouldReceive('filas')->once()->with($filtros)
            ->andReturn(LazyCollection::make([[5, '01/11/2026', '08:30']]));
    });

    $respuesta = $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('reportes.solicitudes.excel', $filtros))
        ->assertOk()
        ->assertDownload('reporte_solicitudes_20261204.xlsx')
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    // Todo .xlsx es un archivo zip: empieza por "PK".
    expect(substr($respuesta->streamedContent(), 0, 2))->toBe('PK');
})->with(['gestor', 'administrador']);

test('el ciudadano y el operativo no descargan el reporte (403)', function (string $rol) {
    test()->partialMock(ReporteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('filas');
    });

    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('reportes.solicitudes.excel'))
        ->assertRedirect(route('error', 403));
})->with(['ciudadano', 'operativo']);

test('con filtros inválidos la descarga vuelve a la pantalla del reporte con el error', function (array $consulta, string $campo) {
    test()->partialMock(ReporteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('filas');
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('reportes.solicitudes.excel', $consulta))
        ->assertRedirect(route('reportes.solicitudes.index'))
        ->assertSessionHasErrors($campo);
})->with([
    'estado que no existe' => [['estado' => 'borrada'], 'estado'],
    'más de 366 días' => [['desde' => '2025-12-03', 'hasta' => '2026-12-04'], 'hasta'],
]);

// ---------------------------------------------------------------------------
// Descarga en PDF
// ---------------------------------------------------------------------------

test('la pantalla tiene el botón de PDF con los mismos filtros', function () {
    $filtros = ['estado' => 'cerrada', 'desde' => '2026-11-01', 'hasta' => '2026-11-30'];
    rhSimularReporte($filtros, rhResumen(), rhPagina([rhSolicitud()]));

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('reportes.solicitudes.index', $filtros))
        ->assertOk()
        ->assertSee('Descargar PDF')
        ->assertSee('href="'.e(route('reportes.solicitudes.pdf', $filtros)).'"', false);
});

test('el gestor y el administrador descargan el reporte en PDF', function (string $rol) {
    $filtros = ['estado' => 'cerrada', 'desde' => '2026-11-01', 'hasta' => '2026-11-30'];
    test()->partialMock(ReporteService::class, function (MockInterface $mock) use ($filtros) {
        $mock->shouldReceive('resumen')->once()->with($filtros)->andReturn(rhResumen());
        $mock->shouldReceive('filas')->once()->with($filtros)
            ->andReturn(LazyCollection::make([[5, '01/11/2026', '08:30']]));
    });

    $respuesta = $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('reportes.solicitudes.pdf', $filtros))
        ->assertOk()
        ->assertDownload('reporte_solicitudes_20261204.pdf')
        ->assertHeader('Content-Type', 'application/pdf');

    expect(substr($respuesta->streamedContent(), 0, 4))->toBe('%PDF');
})->with(['gestor', 'administrador']);

test('el ciudadano y el operativo no descargan el PDF (403)', function (string $rol) {
    test()->partialMock(ReporteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('resumen');
        $mock->shouldNotReceive('filas');
    });

    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('reportes.solicitudes.pdf'))
        ->assertRedirect(route('error', 403));
})->with(['ciudadano', 'operativo']);

test('con filtros inválidos el PDF vuelve a la pantalla del reporte con el error', function () {
    test()->partialMock(ReporteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('resumen');
        $mock->shouldNotReceive('filas');
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('reportes.solicitudes.pdf', ['desde' => '2025-12-03', 'hasta' => '2026-12-04']))
        ->assertRedirect(route('reportes.solicitudes.index'))
        ->assertSessionHasErrors(['hasta' => 'El rango del reporte no puede superar 366 días.']);
});
