<?php

/*
|--------------------------------------------------------------------------
| Pruebas HTTP de GestionSolicitudController (bandeja del gestor)
|--------------------------------------------------------------------------
|
| No usan MySQL: los Services se reemplazan por mocks y el gestor con sesión
| es un modelo en memoria (id 99). Las reglas de negocio ya las prueban los
| tests de SolicitudService y TramiteService.
|
|   php artisan test --filter=GestionSolicitudTest
|
*/

use App\Models\Ciudadano;
use App\Models\EmpresaRecolectora;
use App\Models\EvidenciasTramite;
use App\Models\Residuo;
use App\Models\Solicitud;
use App\Models\Tramite;
use App\Services\SolicitudService;
use App\Services\TramiteService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

/** Solicitud en memoria con las relaciones que usan las vistas del gestor. */
function solicitudGestion(array $cambios = [], array $tramites = []): Solicitud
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
        'estado_solicitud' => 'pendiente',
    ], $cambios));

    $solicitud->setRelation('ciudadano', (new Ciudadano)->forceFill([
        'nombre_ciudadano' => 'Luis',
        'apellido_ciudadano' => 'Reportero',
        'email_ciudadano' => 'luis@example.test',
    ]));
    $solicitud->setRelation('residuo', (new Residuo)->forceFill(['nombre_tipo_residuo' => 'Ordinarios']));
    $solicitud->setRelation('evidencias', new Collection);
    $solicitud->setRelation('tramites', new Collection($tramites));

    return $solicitud;
}

/** Empresa en memoria. */
function empresaGestion(int $id, string $nombre): EmpresaRecolectora
{
    return (new EmpresaRecolectora)->forceFill([
        'id_empresas' => $id,
        'id_tipo_residuo' => 1,
        'nombre' => $nombre,
    ]);
}

/** Trámite en memoria con su empresa. */
function tramiteGestion(string $estado = 'asignado', ?EmpresaRecolectora $empresa = null): Tramite
{
    $empresa ??= empresaGestion(1, 'PromoAmbiental');

    $tramite = (new Tramite)->forceFill([
        'id_tramite' => 7,
        'id_solicitud' => 5,
        'id_empresas' => $empresa->id_empresas,
        'observaciones' => null,
        'fecha_creacion' => '2026-12-01 09:00:00',
        'fecha_limite' => '2026-12-02 21:00:00',
        'estado_tramite' => $estado,
    ]);
    $tramite->setRelation('empresa', $empresa);
    $tramite->setRelation('evidencias', new Collection);

    return $tramite;
}

// ---------------------------------------------------------------------------
// Acceso
// ---------------------------------------------------------------------------

test('sin sesión, la bandeja del gestor manda al login', function () {
    $this->get(route('gestion.solicitudes.index'))->assertRedirect(route('login'));
});

test('otros roles no entran a la bandeja del gestor (403)', function (string $rol) {
    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->get(route('gestion.solicitudes.index'))
        ->assertRedirect(route('error', 403));
})->with(['ciudadano', 'operativo', 'administrador']);

test('otros roles no pueden cancelar desde la bandeja del gestor (403)', function (string $rol) {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('cancelar');
    });

    $this->actingAs(ciudadanoConRol($rol), 'ciudadano')
        ->delete(route('gestion.solicitudes.destroy', 5))
        ->assertRedirect(route('error', 403));
})->with(['ciudadano', 'operativo']);

test('un id que no es número no existe en la bandeja (404)', function () {
    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get('/gestion/solicitudes/abc')
        ->assertRedirect(route('error', 404));
});

// ---------------------------------------------------------------------------
// index
// ---------------------------------------------------------------------------

test('sin filtro muestra las solicitudes pendientes de todos los ciudadanos', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listarPorEstado')->once()->with('pendiente')
            ->andReturn(new Collection([solicitudGestion()]));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.index'))
        ->assertOk()
        ->assertSee('Bandeja del gestor')
        ->assertSee('1 solicitud pendiente.')
        ->assertSee('N.º de solicitud')
        ->assertSee('Ver detalle')
        ->assertSee('Luis Reportero')
        ->assertSee('Pardo Rubio')
        ->assertSee('01/12/2026 08:30')
        ->assertSee(route('gestion.solicitudes.show', 5), false);
});

test('filtra la bandeja por el estado elegido', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listarPorEstado')->once()->with('atendida')->andReturn(new Collection);
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.index', ['estado' => 'atendida']))
        ->assertOk()
        ->assertSee('No hay solicitudes atendidas.')
        ->assertSee('aria-current="page">Atendidas</a>', false);
});

test('el resumen usa plural y la pestaña activa no se repite como título', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('listarPorEstado')->once()->with('en_proceso')
            ->andReturn(new Collection([solicitudGestion(['id_solicitud' => 5]), solicitudGestion(['id_solicitud' => 6])]));
    });

    $respuesta = $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.index', ['estado' => 'en_proceso']))
        ->assertOk()
        ->assertSee('2 solicitudes en proceso.');

    expect(substr_count($respuesta->getContent(), 'aria-current="page">'))->toBe(1)
        ->and($respuesta->getContent())->not->toContain('<h2>');
});

test('un estado que no existe vuelve a la bandeja sin filtro con el error', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('listarPorEstado');
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.index', ['estado' => 'borrada']))
        ->assertRedirect(route('gestion.solicitudes.index'))
        ->assertSessionHasErrors(['estado' => 'Elige un estado de la lista.']);
});

// ---------------------------------------------------------------------------
// show
// ---------------------------------------------------------------------------

test('una solicitud pendiente muestra el formulario para asignar y el botón para cancelar', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtener')->once()->with(5)->andReturn(solicitudGestion());
    });
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('empresasDisponibles')->once()->with(5)->andReturn(new Collection([
            empresaGestion(1, 'PromoAmbiental'),
            empresaGestion(3, 'Recicla Chapinero'),
        ]));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Solicitud #5')
        ->assertSee('luis@example.test')
        ->assertSee('Aún no se asigna una empresa.')
        ->assertSee('Asignar a una empresa')
        ->assertSee(route('gestion.tramites.store', 5), false)
        ->assertSee('Empresa por defecto del tipo de residuo')
        ->assertSee('Recicla Chapinero')
        ->assertSee('Cancelar solicitud')
        ->assertSee('name="_method" value="DELETE"', false)
        ->assertDontSee('Reasignar')
        ->assertDontSee('Cerrar solicitud');
});

test('una solicitud en proceso muestra el trámite vigente y el formulario para reasignar', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtener')->with(5)
            ->andReturn(solicitudGestion(['estado_solicitud' => 'en_proceso'], [tramiteGestion('en_ejecucion')]));
    });
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('empresasDisponibles')->once()->with(5)->andReturn(new Collection([
            empresaGestion(1, 'PromoAmbiental'),
            empresaGestion(3, 'Recicla Chapinero'),
        ]));
        $mock->shouldReceive('obtener')->with(7)->andReturn(tramiteGestion('en_ejecucion'));
    });

    $respuesta = $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Reasignar el trámite #7')
        ->assertSee(route('gestion.tramites.update', 7), false)
        ->assertSee('name="_method" value="PUT"', false)
        ->assertSee('Empresa actual: PromoAmbiental')
        ->assertSee('<option value="3"', false)
        ->assertDontSee('Asignar a una empresa')
        ->assertDontSee('Cancelar solicitud');

    // La empresa actual no aparece como opción para reasignar.
    expect($respuesta->getContent())->not->toContain('<option value="1"');
});

test('una solicitud atendida muestra el botón para cerrar y no busca empresas', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtener')->with(5)
            ->andReturn(solicitudGestion(['estado_solicitud' => 'atendida'], [tramiteGestion('finalizado')]));
    });
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('empresasDisponibles');
        $mock->shouldReceive('obtener')->with(7)->andReturn(tramiteGestion('finalizado'));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Cerrar solicitud')
        ->assertSee(route('gestion.solicitudes.cerrar', 5), false)
        ->assertSee('name="_method" value="PATCH"', false)
        ->assertSee('finalizado')
        ->assertDontSee('Reasignar')
        ->assertDontSee('Asignar a una empresa');
});

test('el gestor ve las fotos que subió la empresa en el último trámite', function () {
    $conFotos = tramiteGestion('finalizado');
    $conFotos->setRelation('evidencias', new Collection([
        (new EvidenciasTramite)->forceFill([
            'id_tramite' => 7,
            'ruta_archivo' => 'evidencias/tramite/recogida.jpg',
            'fecha_evidencia' => '2026-12-02',
            'descripcion' => 'Esquina limpia',
        ]),
    ]));

    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtener')->with(5)
            ->andReturn(solicitudGestion(['estado_solicitud' => 'atendida'], [tramiteGestion('finalizado')]));
    });
    $this->mock(TramiteService::class, function (MockInterface $mock) use ($conFotos) {
        $mock->shouldReceive('obtener')->once()->with(7)->andReturn($conFotos);
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.show', 5))
        ->assertOk()
        ->assertSee('Fotos de la empresa (trámite #7)')
        ->assertSee('evidencias/tramite/recogida.jpg')
        ->assertSee('alt="Esquina limpia"', false);
});

test('sin trámite no busca fotos de la empresa', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtener')->with(5)->andReturn(solicitudGestion());
    });
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('empresasDisponibles')->andReturn(new Collection);
        $mock->shouldNotReceive('obtener');
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.show', 5))
        ->assertOk()
        ->assertDontSee('Fotos de la empresa');
});

test('con trámite pero sin fotos de la empresa lo dice', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtener')->with(5)
            ->andReturn(solicitudGestion(['estado_solicitud' => 'en_proceso'], [tramiteGestion()]));
    });
    $this->mock(TramiteService::class, function (MockInterface $mock) {
        $mock->shouldReceive('empresasDisponibles')->andReturn(new Collection);
        $mock->shouldReceive('obtener')->with(7)->andReturn(tramiteGestion());
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.show', 5))
        ->assertOk()
        ->assertSee('La empresa aún no ha subido fotos.');
});

test('el detalle de una solicitud que no existe lleva a 404', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('obtener')->with(404)
            ->andThrow((new ModelNotFoundException)->setModel(Solicitud::class, [404]));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->get(route('gestion.solicitudes.show', 404))
        ->assertRedirect(route('error', 404));
});

// ---------------------------------------------------------------------------
// cerrar y cancelar
// ---------------------------------------------------------------------------

test('cierra una solicitud con el id del gestor de la sesión', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cerrar')->once()->with(5, 99)
            ->andReturn(solicitudGestion(['estado_solicitud' => 'cerrada']));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->patch(route('gestion.solicitudes.cerrar', 5))
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHas('success', 'La solicitud quedó cerrada.');
});

test('si el Service no deja cerrar, vuelve al detalle con el mensaje', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cerrar')->andThrow(ValidationException::withMessages([
            'estado_solicitud' => 'No se puede cerrar: el trámite aún no está finalizado.',
        ]));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->from(route('gestion.solicitudes.show', 5))
        ->patch(route('gestion.solicitudes.cerrar', 5))
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHasErrors(['estado_solicitud' => 'No se puede cerrar: el trámite aún no está finalizado.']);
});

test('al volver al detalle, el mensaje del Service se ve en pantalla', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cerrar')->andThrow(ValidationException::withMessages([
            'estado_solicitud' => 'No se puede cerrar: el trámite aún no está finalizado.',
        ]));
        $mock->shouldReceive('obtener')->with(5)->andReturn(solicitudGestion(['estado_solicitud' => 'atendida']));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->from(route('gestion.solicitudes.show', 5))
        ->followingRedirects()
        ->patch(route('gestion.solicitudes.cerrar', 5))
        ->assertOk()
        ->assertSee('No se puede cerrar: el trámite aún no está finalizado.');
});

test('cancela una solicitud pendiente con el id del gestor de la sesión', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cancelar')->once()->with(5, 99)
            ->andReturn(solicitudGestion(['estado_solicitud' => 'cancelada']));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->delete(route('gestion.solicitudes.destroy', 5))
        ->assertRedirect(route('gestion.solicitudes.index'))
        ->assertSessionHas('success', 'La solicitud #5 quedó cancelada.');
});

test('si el Service no deja cancelar, vuelve al detalle con el mensaje', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cancelar')->andThrow(ValidationException::withMessages([
            'estado_solicitud' => 'Solo se puede cancelar una solicitud pendiente.',
        ]));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->from(route('gestion.solicitudes.show', 5))
        ->delete(route('gestion.solicitudes.destroy', 5))
        ->assertRedirect(route('gestion.solicitudes.show', 5))
        ->assertSessionHasErrors(['estado_solicitud' => 'Solo se puede cancelar una solicitud pendiente.']);
});

test('si el Service niega el permiso al cerrar, lleva a 403', function () {
    $this->mock(SolicitudService::class, function (MockInterface $mock) {
        $mock->shouldReceive('cerrar')
            ->andThrow(new AuthorizationException('No tienes permiso para realizar esta acción.'));
    });

    $this->actingAs(ciudadanoConRol('gestor'), 'ciudadano')
        ->patch(route('gestion.solicitudes.cerrar', 5))
        ->assertRedirect(route('error', 403));
});
